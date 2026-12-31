<?php

namespace App\Http\Controllers\api;

use App\Http\Controllers\Controller;
use App\Models\SocialFriendship;
use App\Models\SocialMessage;
use App\Models\SocialParty;
use App\Models\SocialPartyMember;
use App\Models\SocialProfile;
use App\Models\SocialReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SocialController extends Controller
{
    private const MAX_FRIENDS = 200;
    private const MAX_PENDING_OUT = 20;
    /** Délai avant de pouvoir redemander en ami après un refus, puis après sa propre annulation. */
    private const DECLINED_WAIT_DAYS = 7;
    private const CANCELLED_WAIT_DAYS = 1;
    private const MAX_PARTY_SIZE = 16;
    private const DEFAULT_PARTY_SIZE = 8;

    private function me(Request $request): SocialProfile
    {
        return $request->attributes->get('social_profile');
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_SLASHES);
    }

    // =========================================================================
    // Présence & état global (un battement toutes les ~30 s)
    // =========================================================================

    public function heartbeat(Request $request): JsonResponse
    {
        $me = $this->me($request);

        $validated = $request->validate([
            'activity_state'   => 'nullable|string|in:launcher,in_game,offline',
            'current_instance' => 'nullable|string|max:64|regex:/^[A-Za-z0-9._-]*$/',
            'current_channel'  => 'nullable|string|in:stable,test',
            'presence_mode'    => 'nullable|string|in:online,dnd,invisible',
            'custom_status'    => 'nullable|string|max:120',
        ]);

        if (array_key_exists('activity_state', $validated) && $validated['activity_state'] !== null) {
            $me->activity_state = $validated['activity_state'];
        } elseif (!$me->activity_state || $me->activity_state === 'offline') {
            $me->activity_state = 'launcher';
        }
        if (array_key_exists('current_instance', $validated)) {
            $me->current_instance = $validated['current_instance'] !== '' ? $validated['current_instance'] : null;
        }
        if (array_key_exists('current_channel', $validated) && $validated['current_channel'] !== null) {
            $me->current_channel = $validated['current_channel'];
        }
        if (array_key_exists('presence_mode', $validated) && $validated['presence_mode'] !== null) {
            $me->presence_mode = $validated['presence_mode'];
        }
        if (array_key_exists('custom_status', $validated)) {
            $status = $this->cleanText((string) ($validated['custom_status'] ?? ''), 120);
            $me->custom_status = $status !== '' ? $status : null;
        }

        $me->last_seen_at = Carbon::now();
        $me->save();

        return $this->json($this->buildSnapshot($me));
    }

    // =========================================================================
    // Recherche de joueurs multi-instances
    // =========================================================================

    public function search(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $raw = trim((string) $request->query('q', ''));
        $q = mb_strtolower($raw, 'UTF-8');

        if (mb_strlen($q, 'UTF-8') < 2 || mb_strlen($q, 'UTF-8') > 64) {
            return $this->json(['results' => []]);
        }

        // Relations existantes pour annoter et exclure les joueurs qui m'ont bloqué.
        $relations = SocialFriendship::where('requester_id', $me->id)
            ->orWhere('addressee_id', $me->id)
            ->get();

        $blockedByOther = [];
        $relationByProfile = [];
        foreach ($relations as $rel) {
            $otherId = $rel->requester_id === $me->id ? $rel->addressee_id : $rel->requester_id;
            if ($rel->status === SocialFriendship::STATUS_BLOCKED) {
                if ($rel->addressee_id === $me->id) {
                    $blockedByOther[$otherId] = true;
                } else {
                    $relationByProfile[$otherId] = 'blocked';
                }
            } elseif ($rel->status === SocialFriendship::STATUS_ACCEPTED) {
                $relationByProfile[$otherId] = 'friend';
            } elseif ($rel->status === SocialFriendship::STATUS_PENDING) {
                $relationByProfile[$otherId] = $rel->requester_id === $me->id ? 'pending_out' : 'pending_in';
            }
        }

        // ESCAPE explicite : SQLite n'a pas de caractère d'échappement par défaut (pseudos avec « _ »).
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q);
        $matches = SocialProfile::where('id', '!=', $me->id)
            ->whereRaw("username_lower LIKE ? ESCAPE '!'", ['%' . $escaped . '%'])
            ->orderByRaw("CASE WHEN username_lower = ? THEN 0 WHEN username_lower LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$q, $escaped . '%'])
            ->orderBy('username_lower')
            ->orderBy('id')
            ->limit(25)
            ->get();

        $results = [];
        foreach ($matches as $profile) {
            if (isset($blockedByOther[$profile->id])) {
                continue;
            }
            // Jamais de présence ici : elle est réservée aux amis et aux membres du même groupe.
            $row = $profile->toCardArray();
            $row['relation'] = $relationByProfile[$profile->id] ?? 'none';
            $results[] = $row;
            if (count($results) >= 15) {
                break;
            }
        }

        return $this->json(['results' => $results]);
    }

    // =========================================================================
    // Amis & blocages
    // =========================================================================

    public function sendFriendRequest(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'target_id' => 'nullable|integer|min:1',
            'username'  => 'nullable|string|min:2|max:64',
            'site_host' => 'nullable|string|max:128',
        ]);

        $target = null;
        if (!empty($validated['target_id'])) {
            $target = SocialProfile::find((int) $validated['target_id']);
        } elseif (!empty($validated['username'])) {
            $q = SocialProfile::where('username_lower', mb_strtolower(trim($validated['username']), 'UTF-8'))
                ->where('id', '!=', $me->id);
            if (!empty($validated['site_host'])) {
                $q->where('site_host', strtolower(trim($validated['site_host'])));
            }
            $homonyms = $q->orderBy('id')->limit(5)->get();
            if ($homonyms->count() > 1) {
                // Même pseudo sur plusieurs sites : le joueur choisit, on ne devine pas.
                return $this->json([
                    'error'   => 'Plusieurs joueurs portent ce pseudo : choisissez le bon dans la liste.',
                    'choices' => $homonyms->map(fn ($p) => $p->toCardArray())->all(),
                ], 409);
            }
            $target = $homonyms->first();
        }

        if (!$target) {
            return $this->json(['error' => 'Joueur introuvable. Il doit s’être connecté au moins une fois au launcher.'], 404);
        }
        if ($target->id === $me->id) {
            return $this->json(['error' => 'Vous ne pouvez pas vous ajouter vous-même.'], 422);
        }

        return $this->json(...DB::transaction(function () use ($me, $target) {
            if ($this->isBlockedEitherWay($me->id, $target->id)) {
                return [['error' => 'Impossible d’envoyer une demande d’ami à ce joueur.'], 403];
            }

            $existing = $this->findFriendshipBetween($me->id, $target->id);
            if ($existing && $existing->status === SocialFriendship::STATUS_ACCEPTED) {
                return [['error' => 'Ce joueur est déjà dans votre liste d’amis.'], 409];
            }
            if ($existing && $existing->status === SocialFriendship::STATUS_PENDING) {
                if ($existing->addressee_id !== $me->id) {
                    return [['error' => 'Une demande d’ami est déjà en attente pour ce joueur.'], 409];
                }
                // Demande réciproque : on accepte directement.
                if ($error = $this->friendLimitError($me->id, $target->id)) {
                    return [['error' => $error], 422];
                }
                $existing->status = SocialFriendship::STATUS_ACCEPTED;
                $existing->save();

                return [['ok' => true, 'accepted' => true, 'snapshot' => $this->buildSnapshot($me)]];
            }
            // Refus ou annulation récente de MA demande : attendre. L'autre joueur, lui, peut toujours demander.
            if ($existing && $existing->requester_id === $me->id) {
                $days = $existing->status === SocialFriendship::STATUS_DECLINED ? self::DECLINED_WAIT_DAYS : self::CANCELLED_WAIT_DAYS;
                if ($existing->updated_at && $existing->updated_at->gt(Carbon::now()->subDays($days))) {
                    return [['error' => 'Vous avez déjà envoyé une demande à ce joueur récemment. Réessayez plus tard.'], 429];
                }
            }

            if ($error = $this->friendLimitError($me->id)) {
                return [['error' => $error], 422];
            }
            $pendingOut = SocialFriendship::where('status', SocialFriendship::STATUS_PENDING)->where('requester_id', $me->id)->count();
            if ($pendingOut >= self::MAX_PENDING_OUT) {
                return [['error' => 'Trop de demandes en attente : annulez-en une ou patientez.'], 422];
            }

            $existing?->delete();
            // pair_key est unique : deux demandes simultanées ne créent jamais deux lignes.
            SocialFriendship::createOrFirst(
                ['pair_key' => SocialFriendship::pairKey($me->id, $target->id)],
                ['requester_id' => $me->id, 'addressee_id' => $target->id, 'status' => SocialFriendship::STATUS_PENDING]
            );

            return [['ok' => true, 'accepted' => false, 'snapshot' => $this->buildSnapshot($me)], 201];
        }));
    }

    public function acceptFriendRequest(Request $request, int $friendship): JsonResponse
    {
        $me = $this->me($request);
        $rel = SocialFriendship::find($friendship);
        if (!$rel || $rel->status !== SocialFriendship::STATUS_PENDING || $rel->addressee_id !== $me->id) {
            return $this->json(['error' => 'Demande d’ami introuvable.'], 404);
        }
        if ($error = $this->friendLimitError($me->id, $rel->requester_id)) {
            return $this->json(['error' => $error], 422);
        }

        $rel->status = SocialFriendship::STATUS_ACCEPTED;
        $rel->save();

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function declineFriendRequest(Request $request, int $friendship): JsonResponse
    {
        $me = $this->me($request);
        $rel = SocialFriendship::find($friendship);
        if (!$rel || $rel->status !== SocialFriendship::STATUS_PENDING
            || ($rel->addressee_id !== $me->id && $rel->requester_id !== $me->id)) {
            return $this->json(['error' => 'Demande d’ami introuvable.'], 404);
        }

        // La ligne est gardée : c'est elle qui empêche de redemander aussitôt.
        $rel->status = $rel->requester_id === $me->id ? SocialFriendship::STATUS_CANCELLED : SocialFriendship::STATUS_DECLINED;
        $rel->save();

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function removeFriend(Request $request, int $profile): JsonResponse
    {
        $me = $this->me($request);
        $rel = $this->findFriendshipBetween($me->id, $profile);
        if (!$rel || $rel->status !== SocialFriendship::STATUS_ACCEPTED) {
            return $this->json(['error' => 'Amitié introuvable.'], 404);
        }

        $rel->delete();

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function blockUser(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'target_id' => 'required|integer|min:1',
        ]);
        $targetId = (int) $validated['target_id'];
        if ($targetId === $me->id) {
            return $this->json(['error' => 'Impossible de vous bloquer vous-même.'], 422);
        }
        $target = SocialProfile::find($targetId);
        if (!$target) {
            return $this->json(['error' => 'Joueur introuvable.'], 404);
        }

        DB::transaction(function () use ($me, $targetId) {
            // Retire toute amitié ou demande existante entre les deux joueurs.
            SocialFriendship::where('status', '!=', SocialFriendship::STATUS_BLOCKED)
                ->where(function ($outer) use ($me, $targetId) {
                    $outer->where(fn ($q) => $q->where('requester_id', $me->id)->where('addressee_id', $targetId))
                        ->orWhere(fn ($q) => $q->where('requester_id', $targetId)->where('addressee_id', $me->id));
                })
                ->delete();

            $this->separateFromParties($me->id, $targetId);

            SocialFriendship::updateOrCreate(
                ['requester_id' => $me->id, 'addressee_id' => $targetId],
                ['status' => SocialFriendship::STATUS_BLOCKED, 'pair_key' => null]
            );
        });

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function unblockUser(Request $request, int $profile): JsonResponse
    {
        $me = $this->me($request);
        SocialFriendship::where('requester_id', $me->id)
            ->where('addressee_id', $profile)
            ->where('status', SocialFriendship::STATUS_BLOCKED)
            ->delete();

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    // =========================================================================
    // Groupes d'amis (Party / Escouade)
    // =========================================================================

    public function createParty(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'name'          => 'nullable|string|max:64',
            'instance_slug' => 'nullable|string|max:64|regex:/^[A-Za-z0-9._-]+$/',
            'channel'       => 'nullable|string|in:stable,test',
            'max_members'   => 'nullable|integer|min:2|max:' . self::MAX_PARTY_SIZE,
        ]);

        $name = $this->cleanText((string) ($validated['name'] ?? ''), 64);
        if ($name === '') {
            $name = 'Groupe de ' . $me->username;
        }
        $instance = $validated['instance_slug'] ?? ($me->current_instance ?: 'geoventure');
        $channel = $validated['channel'] ?? ($me->current_channel ?: 'stable');
        $maxMembers = (int) ($validated['max_members'] ?? self::DEFAULT_PARTY_SIZE);

        DB::transaction(function () use ($me, $name, $instance, $channel, $maxMembers) {
            $this->leaveAnyJoinedParty($me->id);

            $party = SocialParty::create([
                'code'          => $this->generatePartyCode(),
                'name'          => $name,
                'leader_id'     => $me->id,
                'instance_slug' => $instance,
                'channel'       => $channel,
                'max_members'   => $maxMembers,
            ]);

            SocialPartyMember::create([
                'party_id'   => $party->id,
                'profile_id' => $me->id,
                'status'     => SocialPartyMember::STATUS_JOINED,
                'joined_at'  => Carbon::now(),
            ]);
        });

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ], 201);
    }

    public function joinPartyByCode(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'code' => 'required|string|min:4|max:16',
        ]);

        $party = SocialParty::where('code', strtoupper(trim($validated['code'])))->first();
        if (!$party) {
            return $this->json(['error' => 'Code de groupe introuvable.'], 404);
        }

        return $this->json(...DB::transaction(fn () => $this->enterParty($me, $party, false)));
    }

    public function inviteToParty(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'target_id' => 'required|integer|min:1',
        ]);

        $partyModel = SocialParty::find($party);
        if (!$partyModel || !$this->isJoinedMember($partyModel->id, $me->id)) {
            return $this->json(['error' => 'Groupe introuvable ou accès refusé.'], 403);
        }

        $targetId = (int) $validated['target_id'];
        if ($targetId === $me->id) {
            return $this->json(['error' => 'Vous êtes déjà dans le groupe.'], 422);
        }

        $target = SocialProfile::find($targetId);
        if (!$target) {
            return $this->json(['error' => 'Joueur introuvable.'], 404);
        }
        if (!$this->areAcceptedFriends($me->id, $targetId)) {
            return $this->json(['error' => 'Vous pouvez inviter seulement vos amis.'], 403);
        }
        if ($this->isBlockedWithAnyMember($partyModel->id, $targetId)) {
            return $this->json(['error' => 'Impossible d’inviter ce joueur.'], 403);
        }

        $joinedCount = SocialPartyMember::where('party_id', $partyModel->id)
            ->where('status', SocialPartyMember::STATUS_JOINED)
            ->count();
        if ($joinedCount >= $partyModel->max_members) {
            return $this->json(['error' => 'Le groupe est complet.'], 409);
        }

        $existing = SocialPartyMember::where('party_id', $partyModel->id)
            ->where('profile_id', $targetId)
            ->first();
        if ($existing && $existing->status === SocialPartyMember::STATUS_JOINED) {
            return $this->json(['error' => 'Ce joueur est déjà membre du groupe.'], 409);
        }
        if ($existing && $existing->status === SocialPartyMember::STATUS_KICKED && $partyModel->leader_id !== $me->id) {
            return $this->json(['error' => 'Ce joueur a été exclu : seul le chef peut le réinviter.'], 403);
        }

        SocialPartyMember::updateOrCreate(
            ['party_id' => $partyModel->id, 'profile_id' => $targetId],
            ['status' => SocialPartyMember::STATUS_INVITED, 'joined_at' => null]
        );

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function acceptPartyInvite(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        $partyModel = SocialParty::find($party);
        if (!$partyModel) {
            return $this->json(['error' => 'Ce groupe n’existe plus.'], 404);
        }

        return $this->json(...DB::transaction(fn () => $this->enterParty($me, $partyModel, true)));
    }

    public function declinePartyInvite(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        SocialPartyMember::where('party_id', $party)
            ->where('profile_id', $me->id)
            ->where('status', SocialPartyMember::STATUS_INVITED)
            ->delete();

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function leaveParty(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        $partyModel = SocialParty::find($party);
        // Membres seulement : un exclu effacerait sinon la trace de son exclusion.
        if ($partyModel && $this->isJoinedMember($partyModel->id, $me->id)) {
            DB::transaction(function () use ($me, $partyModel) {
                $this->removeMemberFromParty($partyModel, $me->id);
            });
        }

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function kickFromParty(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'target_id' => 'required|integer|min:1',
        ]);

        $partyModel = SocialParty::find($party);
        if (!$partyModel || $partyModel->leader_id !== $me->id) {
            return $this->json(['error' => 'Seul le chef du groupe peut exclure un membre.'], 403);
        }

        $targetId = (int) $validated['target_id'];
        if ($targetId === $me->id) {
            return $this->json(['error' => 'Utilisez « Quitter le groupe » pour partir.'], 422);
        }

        DB::transaction(function () use ($partyModel, $targetId) {
            $member = SocialPartyMember::where('party_id', $partyModel->id)->where('profile_id', $targetId)->first();
            if ($member && $member->status === SocialPartyMember::STATUS_JOINED) {
                $this->kickMember($partyModel, $member);
            } elseif ($member && $member->status === SocialPartyMember::STATUS_INVITED) {
                $member->delete();
            }
        });

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function transferPartyLeader(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'target_id' => 'required|integer|min:1',
        ]);

        $partyModel = SocialParty::find($party);
        if (!$partyModel || $partyModel->leader_id !== $me->id) {
            return $this->json(['error' => 'Seul le chef du groupe peut transférer le rôle.'], 403);
        }

        $targetId = (int) $validated['target_id'];
        if (!$this->isJoinedMember($partyModel->id, $targetId)) {
            return $this->json(['error' => 'Ce joueur n’est pas membre du groupe.'], 422);
        }

        $partyModel->leader_id = $targetId;
        $partyModel->save();

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function updateParty(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'instance_slug' => 'required|string|max:64|regex:/^[A-Za-z0-9._-]+$/',
            'channel'       => 'nullable|string|in:stable,test',
            'name'          => 'nullable|string|max:64',
        ]);

        $partyModel = SocialParty::find($party);
        if (!$partyModel || $partyModel->leader_id !== $me->id) {
            return $this->json(['error' => 'Seul le chef peut modifier l’instance du groupe.'], 403);
        }

        $partyModel->instance_slug = $validated['instance_slug'];
        if (!empty($validated['channel'])) {
            $partyModel->channel = $validated['channel'];
        }
        if (array_key_exists('name', $validated)) {
            $clean = $this->cleanText((string) $validated['name'], 64);
            if ($clean !== '') {
                $partyModel->name = $clean;
            }
        }
        $partyModel->save();

        return $this->json([
            'ok'       => true,
            'snapshot' => $this->buildSnapshot($me),
        ]);
    }

    public function launchParty(Request $request, int $party): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'instance_slug' => 'nullable|string|max:64|regex:/^[A-Za-z0-9._-]+$/',
            'channel'       => 'nullable|string|in:stable,test',
        ]);

        $partyModel = SocialParty::find($party);
        if (!$partyModel || $partyModel->leader_id !== $me->id) {
            return $this->json(['error' => 'Seul le chef peut lancer la session de groupe.'], 403);
        }

        if (!empty($validated['instance_slug'])) {
            $partyModel->instance_slug = $validated['instance_slug'];
        }
        if (!empty($validated['channel'])) {
            $partyModel->channel = $validated['channel'];
        }
        $partyModel->launch_nonce = Str::random(16);
        $partyModel->launch_requested_at = Carbon::now();
        $partyModel->save();

        return $this->json([
            'ok'           => true,
            'launch_nonce' => $partyModel->launch_nonce,
            'snapshot'     => $this->buildSnapshot($me),
        ]);
    }

    // =========================================================================
    // Messagerie (Chat de groupe & Messages privés)
    // =========================================================================

    public function getMessages(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'channel'  => 'required|string|in:party,dm',
            'party_id' => 'nullable|integer|min:1',
            'peer_id'  => 'nullable|integer|min:1',
            'after_id' => 'nullable|integer|min:0',
        ]);

        $afterId = (int) ($validated['after_id'] ?? 0);

        if ($validated['channel'] === SocialMessage::CHANNEL_PARTY) {
            $partyId = (int) ($validated['party_id'] ?? 0);
            if ($partyId <= 0 || !$this->isJoinedMember($partyId, $me->id)) {
                return $this->json(['error' => 'Accès au chat de groupe refusé.'], 403);
            }

            $query = SocialMessage::with('sender')
                ->where('channel_type', SocialMessage::CHANNEL_PARTY)
                ->where('party_id', $partyId)
                // Un nouveau venu ne lit pas ce qui s'est dit avant son arrivée.
                ->where('created_at', '>=', SocialPartyMember::where('party_id', $partyId)->where('profile_id', $me->id)->value('joined_at'));
            if ($afterId > 0) {
                $query->where('id', '>', $afterId)->orderBy('id')->limit(60);
                $rows = $query->get();
            } else {
                $rows = $query->orderByDesc('id')->limit(60)->get()->reverse()->values();
            }

            return $this->json([
                'messages' => $rows->map(fn ($m) => $this->formatMessage($m))->values()->all(),
            ]);
        }

        // Messages privés (DM) : uniquement entre amis acceptés.
        $peerId = (int) ($validated['peer_id'] ?? 0);
        if ($peerId <= 0 || !$this->areAcceptedFriends($me->id, $peerId)) {
            return $this->json(['error' => 'Vous devez être ami avec ce joueur pour consulter les messages privés.'], 403);
        }

        // Marque les messages reçus de cet ami comme lus.
        SocialMessage::where('channel_type', SocialMessage::CHANNEL_DM)
            ->where('sender_id', $peerId)
            ->where('recipient_id', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => Carbon::now()]);

        $query = SocialMessage::with('sender')
            ->where('channel_type', SocialMessage::CHANNEL_DM)
            ->where(function ($q) use ($me, $peerId) {
                $q->where(fn ($a) => $a->where('sender_id', $me->id)->where('recipient_id', $peerId))
                    ->orWhere(fn ($b) => $b->where('sender_id', $peerId)->where('recipient_id', $me->id));
            });

        if ($afterId > 0) {
            $rows = $query->where('id', '>', $afterId)->orderBy('id')->limit(60)->get();
        } else {
            $rows = $query->orderByDesc('id')->limit(60)->get()->reverse()->values();
        }

        return $this->json([
            'messages' => $rows->map(fn ($m) => $this->formatMessage($m))->values()->all(),
        ]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $me = $this->me($request);
        $validated = $request->validate([
            'channel'  => 'required|string|in:party,dm',
            'party_id' => 'nullable|integer|min:1',
            'peer_id'  => 'nullable|integer|min:1',
            'body'     => 'required|string|max:500',
        ]);

        $body = $this->cleanText($validated['body'], 500);
        if ($body === '') {
            return $this->json(['error' => 'Le message ne peut pas être vide.'], 422);
        }

        if ($validated['channel'] === SocialMessage::CHANNEL_PARTY) {
            $partyId = (int) ($validated['party_id'] ?? 0);
            if ($partyId <= 0 || !$this->isJoinedMember($partyId, $me->id)) {
                return $this->json(['error' => 'Vous devez être membre du groupe pour écrire ici.'], 403);
            }

            $msg = SocialMessage::create([
                'channel_type' => SocialMessage::CHANNEL_PARTY,
                'party_id'     => $partyId,
                'sender_id'    => $me->id,
                'body'         => $body,
            ]);
            $msg->setRelation('sender', $me);

            return $this->json(['ok' => true, 'message' => $this->formatMessage($msg)], 201);
        }

        $peerId = (int) ($validated['peer_id'] ?? 0);
        if ($peerId <= 0 || !$this->areAcceptedFriends($me->id, $peerId) || $this->isBlockedEitherWay($me->id, $peerId)) {
            return $this->json(['error' => 'Impossible d’envoyer un message privé à ce joueur.'], 403);
        }

        $msg = SocialMessage::create([
            'channel_type' => SocialMessage::CHANNEL_DM,
            'sender_id'    => $me->id,
            'recipient_id' => $peerId,
            'body'         => $body,
        ]);
        $msg->setRelation('sender', $me);

        return $this->json(['ok' => true, 'message' => $this->formatMessage($msg)], 201);
    }

    /** Signale un message reçu : l'équipe en garde une copie dans le panel. */
    public function reportMessage(Request $request, int $message): JsonResponse
    {
        $me = $this->me($request);
        $msg = SocialMessage::with('sender')->find($message);
        $canRead = $msg && $msg->sender_id !== $me->id && ($msg->channel_type === SocialMessage::CHANNEL_DM
            ? $msg->recipient_id === $me->id
            : $this->isJoinedMember((int) $msg->party_id, $me->id));
        if (!$canRead) {
            return $this->json(['error' => 'Message introuvable.'], 404);
        }

        SocialReport::firstOrCreate(
            ['reporter_id' => $me->id, 'message_id' => $msg->id],
            [
                'target_id'     => $msg->sender_id,
                'reporter_name' => $me->username,
                'target_name'   => $msg->sender?->username ?? '?',
                'body'          => $msg->body,
                'status'        => SocialReport::STATUS_OPEN,
            ]
        );

        return $this->json(['ok' => true]);
    }

    // =========================================================================
    // Helpers internes
    // =========================================================================

    private function buildSnapshot(SocialProfile $me): array
    {
        $relations = SocialFriendship::with(['requester', 'addressee'])
            ->where('requester_id', $me->id)
            ->orWhere('addressee_id', $me->id)
            ->get();

        $unreadBySender = SocialMessage::select('sender_id', DB::raw('COUNT(*) as cnt'))
            ->where('channel_type', SocialMessage::CHANNEL_DM)
            ->where('recipient_id', $me->id)
            ->whereNull('read_at')
            ->groupBy('sender_id')
            ->pluck('cnt', 'sender_id')
            ->all();

        $friends = [];
        $incoming = [];
        $outgoing = [];
        $blocked = [];
        // Seuls les messages d'amis actuels comptent : les autres ne sont plus lisibles.
        $unreadTotal = 0;

        foreach ($relations as $rel) {
            $isRequester = $rel->requester_id === $me->id;
            $other = $isRequester ? $rel->addressee : $rel->requester;
            if (!$other) {
                continue;
            }

            if ($rel->status === SocialFriendship::STATUS_ACCEPTED) {
                $row = $other->toPublicArray(false);
                $row['friendship_id'] = $rel->id;
                $row['unread_count'] = (int) ($unreadBySender[$other->id] ?? 0);
                $friends[] = $row;
                $unreadTotal += $row['unread_count'];
            } elseif ($rel->status === SocialFriendship::STATUS_PENDING) {
                $entry = [
                    'friendship_id' => $rel->id,
                    'created_at'    => $rel->created_at?->toIso8601String(),
                    'profile'       => $other->toCardArray(),
                ];
                if ($isRequester) {
                    $outgoing[] = $entry;
                } else {
                    $incoming[] = $entry;
                }
            } elseif ($rel->status === SocialFriendship::STATUS_BLOCKED && $isRequester) {
                $blocked[] = [
                    'id'        => $other->id,
                    'username'  => $other->username,
                    'site_host' => $other->site_host,
                    'skin_url'  => $other->skin_url,
                ];
            }
        }

        // Tri des amis : en jeu -> en ligne -> ne pas déranger -> hors ligne, puis alphabétique.
        $order = ['in_game' => 0, 'online' => 1, 'dnd' => 2, 'offline' => 3];
        usort($friends, function ($a, $b) use ($order) {
            $oa = $order[$a['status']] ?? 9;
            $ob = $order[$b['status']] ?? 9;
            return $oa !== $ob ? ($oa <=> $ob) : strcasecmp($a['username'], $b['username']);
        });

        // Groupe actif du joueur
        $joinedMembership = SocialPartyMember::with(['party.members.profile'])
            ->where('profile_id', $me->id)
            ->where('status', SocialPartyMember::STATUS_JOINED)
            ->first();

        $partyPayload = null;
        if ($joinedMembership && $joinedMembership->party) {
            $p = $joinedMembership->party;
            $members = [];
            $invited = [];
            foreach ($p->members as $m) {
                if (!$m->profile) {
                    continue;
                }
                if ($m->status === SocialPartyMember::STATUS_JOINED) {
                    $info = $m->profile->toPublicArray($m->profile_id === $me->id);
                    $info['is_leader'] = $m->profile_id === $p->leader_id;
                    $members[] = $info;
                } elseif ($m->status === SocialPartyMember::STATUS_INVITED) {
                    $invited[] = $m->profile->toCardArray();
                }
            }
            usort($members, fn ($a, $b) => ($b['is_leader'] <=> $a['is_leader']) ?: strcasecmp($a['username'], $b['username']));

            $partyPayload = [
                'id'                  => $p->id,
                'code'                => $p->code,
                'name'                => $p->name,
                'leader_id'           => $p->leader_id,
                'is_leader'           => $p->leader_id === $me->id,
                'instance_slug'       => $p->instance_slug,
                'channel'             => $p->channel ?: 'stable',
                'max_members'         => $p->max_members,
                'launch_nonce'        => $p->launch_nonce,
                'launch_requested_at' => $p->launch_requested_at?->toIso8601String(),
                'members'             => $members,
                'invited'             => $invited,
            ];
        }

        // Invitations de groupe reçues
        $invites = SocialPartyMember::with(['party.leader', 'party.members'])
            ->where('profile_id', $me->id)
            ->where('status', SocialPartyMember::STATUS_INVITED)
            ->get()
            ->filter(fn ($m) => $m->party !== null)
            ->map(function ($m) {
                $p = $m->party;
                $joinedCount = $p->members->where('status', SocialPartyMember::STATUS_JOINED)->count();
                return [
                    'party_id'      => $p->id,
                    'code'          => $p->code,
                    'name'          => $p->name,
                    'instance_slug' => $p->instance_slug,
                    'channel'       => $p->channel ?: 'stable',
                    'leader_name'   => $p->leader?->username ?? '?',
                    'member_count'  => $joinedCount,
                    'max_members'   => $p->max_members,
                ];
            })
            ->values()
            ->all();

        return [
            'me'                => $me->toPublicArray(true),
            'friends'           => $friends,
            'incoming_requests' => $incoming,
            'outgoing_requests' => $outgoing,
            'blocked'           => $blocked,
            'party'             => $partyPayload,
            'party_invites'     => $invites,
            'unread_dm_total'   => $unreadTotal,
            'server_time'       => Carbon::now()->toIso8601String(),
        ];
    }

    private function formatMessage(SocialMessage $m): array
    {
        return [
            'id'           => $m->id,
            'channel'      => $m->channel_type,
            'party_id'     => $m->party_id,
            'sender_id'    => $m->sender_id,
            'sender_name'  => $m->sender?->username ?? '?',
            'sender_skin'  => $m->sender?->skin_url,
            'recipient_id' => $m->recipient_id,
            'body'         => $m->body,
            'created_at'   => $m->created_at?->toIso8601String(),
        ];
    }

    private function findFriendshipBetween(int $a, int $b): ?SocialFriendship
    {
        return SocialFriendship::where('pair_key', SocialFriendship::pairKey($a, $b))->first();
    }

    private function friendLimitError(int ...$profileIds): ?string
    {
        foreach ($profileIds as $i => $id) {
            $count = SocialFriendship::where('status', SocialFriendship::STATUS_ACCEPTED)
                ->where(fn ($q) => $q->where('requester_id', $id)->orWhere('addressee_id', $id))
                ->count();
            if ($count >= self::MAX_FRIENDS) {
                return $i === 0 ? 'Limite de ' . self::MAX_FRIENDS . ' amis atteinte.' : 'La liste d’amis de ce joueur est pleine.';
            }
        }
        return null;
    }

    /**
     * Fait entrer un joueur dans un groupe (code ou invitation). À appeler dans une transaction.
     *
     * @return array{0: array, 1?: int}
     */
    private function enterParty(SocialProfile $me, SocialParty $party, bool $byInvite): array
    {
        $membership = SocialPartyMember::where('party_id', $party->id)->where('profile_id', $me->id)->first();
        if ($membership && $membership->status === SocialPartyMember::STATUS_JOINED) {
            return [['ok' => true, 'snapshot' => $this->buildSnapshot($me)]];
        }
        if ($byInvite && (!$membership || $membership->status !== SocialPartyMember::STATUS_INVITED)) {
            return [['error' => 'Invitation introuvable.'], 404];
        }
        if (($membership && $membership->status === SocialPartyMember::STATUS_KICKED)
            || $this->isBlockedWithAnyMember($party->id, $me->id)) {
            return [['error' => 'Impossible de rejoindre ce groupe.'], 403];
        }

        $joined = SocialPartyMember::where('party_id', $party->id)->where('status', SocialPartyMember::STATUS_JOINED)->lockForUpdate()->count();
        if ($joined >= $party->max_members) {
            return [['error' => 'Ce groupe est complet.'], 409];
        }

        $this->leaveAnyJoinedParty($me->id, $party->id);
        SocialPartyMember::updateOrCreate(
            ['party_id' => $party->id, 'profile_id' => $me->id],
            ['status' => SocialPartyMember::STATUS_JOINED, 'joined_at' => Carbon::now()]
        );

        return [['ok' => true, 'snapshot' => $this->buildSnapshot($me)]];
    }

    /** Exclut un membre : il est retenu comme exclu et l'ancien code ne marche plus. */
    private function kickMember(SocialParty $party, SocialPartyMember $member): void
    {
        $member->update(['status' => SocialPartyMember::STATUS_KICKED, 'joined_at' => null]);
        $party->update(['code' => $this->generatePartyCode()]);
    }

    /** Après un blocage, les deux joueurs ne partagent plus ni groupe ni invitation. */
    private function separateFromParties(int $meId, int $otherId): void
    {
        $rows = SocialPartyMember::with('party')->whereIn('profile_id', [$meId, $otherId])
            ->where('status', '!=', SocialPartyMember::STATUS_KICKED)->get()->groupBy('party_id');
        foreach ($rows as $members) {
            $mine = $members->firstWhere('profile_id', $meId);
            $theirs = $members->firstWhere('profile_id', $otherId);
            $party = $members->first()->party;
            if (!$mine || !$theirs || !$party) {
                continue;
            }
            if ($theirs->status === SocialPartyMember::STATUS_INVITED) {
                $theirs->delete();
            } elseif ($mine->status === SocialPartyMember::STATUS_INVITED) {
                $mine->delete();
            } elseif ($party->leader_id === $meId) {
                $this->kickMember($party, $theirs);
            } else {
                $this->removeMemberFromParty($party, $meId);
            }
        }
    }

    private function isBlockedWithAnyMember(int $partyId, int $profileId): bool
    {
        $members = SocialPartyMember::where('party_id', $partyId)->where('status', SocialPartyMember::STATUS_JOINED)->pluck('profile_id');

        return SocialFriendship::where('status', SocialFriendship::STATUS_BLOCKED)
            ->where(function ($q) use ($members, $profileId) {
                $q->where(fn ($x) => $x->where('requester_id', $profileId)->whereIn('addressee_id', $members))
                    ->orWhere(fn ($y) => $y->where('addressee_id', $profileId)->whereIn('requester_id', $members));
            })
            ->exists();
    }

    private function areAcceptedFriends(int $a, int $b): bool
    {
        return SocialFriendship::where('status', SocialFriendship::STATUS_ACCEPTED)
            ->where(function ($q) use ($a, $b) {
                $q->where(fn ($x) => $x->where('requester_id', $a)->where('addressee_id', $b))
                    ->orWhere(fn ($y) => $y->where('requester_id', $b)->where('addressee_id', $a));
            })
            ->exists();
    }

    private function isBlockedEitherWay(int $a, int $b): bool
    {
        return SocialFriendship::where('status', SocialFriendship::STATUS_BLOCKED)
            ->where(function ($q) use ($a, $b) {
                $q->where(fn ($x) => $x->where('requester_id', $a)->where('addressee_id', $b))
                    ->orWhere(fn ($y) => $y->where('requester_id', $b)->where('addressee_id', $a));
            })
            ->exists();
    }

    private function isJoinedMember(int $partyId, int $profileId): bool
    {
        return SocialPartyMember::where('party_id', $partyId)
            ->where('profile_id', $profileId)
            ->where('status', SocialPartyMember::STATUS_JOINED)
            ->exists();
    }

    private function leaveAnyJoinedParty(int $profileId, ?int $exceptPartyId = null): void
    {
        $memberships = SocialPartyMember::with('party')
            ->where('profile_id', $profileId)
            ->where('status', SocialPartyMember::STATUS_JOINED)
            ->when($exceptPartyId !== null, fn ($q) => $q->where('party_id', '!=', $exceptPartyId))
            ->get();

        foreach ($memberships as $m) {
            if ($m->party) {
                $this->removeMemberFromParty($m->party, $profileId);
            } else {
                $m->delete();
            }
        }
    }

    private function removeMemberFromParty(SocialParty $party, int $profileId): void
    {
        SocialPartyMember::where('party_id', $party->id)
            ->where('profile_id', $profileId)
            ->delete();

        $remaining = SocialPartyMember::where('party_id', $party->id)
            ->where('status', SocialPartyMember::STATUS_JOINED)
            ->orderBy('joined_at')
            ->orderBy('id')
            ->first();

        if (!$remaining) {
            $party->delete();
            return;
        }

        if ($party->leader_id === $profileId) {
            $party->leader_id = $remaining->profile_id;
            $party->save();
        }
    }

    private function generatePartyCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($try = 0; $try < 12; $try++) {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = 'NX-' . $suffix;
            if (!SocialParty::where('code', $code)->exists()) {
                return $code;
            }
        }
        return 'NX-' . strtoupper(Str::random(10));
    }

    private function cleanText(string $raw, int $maxLen): string
    {
        // Caractères de contrôle et inversions du sens d'écriture (texte trompeur).
        $clean = preg_replace('/[\x00-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $raw) ?? '';
        $clean = trim($clean);
        return mb_substr($clean, 0, $maxLen, 'UTF-8');
    }
}
