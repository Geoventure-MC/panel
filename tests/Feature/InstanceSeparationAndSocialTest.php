<?php

namespace Tests\Feature;

use App\Models\OptionsAzuriom;
use App\Models\OptionsGeneral;
use App\Models\OptionsLauncherContent;
use App\Models\OptionsNotification;
use App\Models\OptionsServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InstanceSeparationAndSocialTest extends TestCase
{
    use RefreshDatabase;

    private function seedInstances(): void
    {
        OptionsGeneral::create([
            'game_folder_name' => 'Nexus',
            'azuriom_url'      => 'https://geoventure.fr',
            'map_url'          => 'https://map.geoventure.fr',
        ]);

        OptionsServer::create([
            'server_id'              => 1000,
            'instance_slug'          => 'geoventure',
            'server_name'            => 'Geoventure',
            'server_ip'              => '82.64.91.24',
            'server_port'            => '2085',
            'type'                   => 'minecraft',
            'site_url'               => 'https://geoventure.fr',
            'map_url'                => 'https://map.geoventure.fr',
            'allow_fallback_account' => true,
            'geoventure_features'    => true,
            'is_default'             => true,
        ]);

        OptionsAzuriom::create([
            'name'       => 'Geoventure',
            'url'        => 'https://geoventure.fr',
            'server_id'  => 1000,
            'is_primary' => true,
        ]);

        OptionsServer::create([
            'server_id'              => 1002,
            'instance_slug'          => 'pokeland',
            'server_name'            => 'Pokéland',
            'server_ip'              => '82.64.91.24',
            'server_port'            => '2093',
            'type'                   => 'minecraft',
            'site_url'               => 'https://pokeland.fr',
            'azauth_url'             => 'https://pokeland.fr',
            'discord_url'            => 'https://discord.gg/pokeland',
            'description'            => 'Cobblemon · NeoForge 1.21.1',
            'allow_fallback_account' => false,
            'geoventure_features'    => false,
            'is_default'             => false,
        ]);

        OptionsServer::create([
            'server_id'              => 1001,
            'instance_slug'          => 'elandor',
            'server_name'            => 'Elandor Chronicles',
            'server_ip'              => '82.64.91.24',
            'server_port'            => '2092',
            'type'                   => 'minecraft',
            'allow_fallback_account' => true,
            'geoventure_features'    => false,
            'is_default'             => false,
        ]);
    }

    private function fakeAzuriomVerify(): void
    {
        Cache::flush();
        Http::fake([
            'https://geoventure.fr/api/auth/verify' => function ($req) {
                $token = $req['access_token'] ?? '';
                return match ($token) {
                    'tok-alice'  => Http::response(['id' => 10, 'username' => 'Alice', 'banned' => false], 200),
                    'tok-charlie' => Http::response(['id' => 11, 'username' => 'Charlie', 'banned' => false], 200),
                    'tok-banned' => Http::response(['id' => 99, 'username' => 'BadGuy', 'banned' => true], 200),
                    'tok-dave'   => Http::response(['id' => 12, 'username' => 'Jean_Mc', 'banned' => false], 200),
                    'tok-geobob' => Http::response(['id' => 13, 'username' => 'BobPoke', 'banned' => false], 200),
                    'tok-panne'  => Http::response('', 503),
                    default      => Http::response(['status' => 'error'], 401),
                };
            },
            'https://pokeland.fr/api/auth/verify' => function ($req) {
                $token = $req['access_token'] ?? '';
                return match ($token) {
                    'tok-bob' => Http::response(['id' => 25, 'username' => 'BobPoke', 'banned' => false], 200),
                    default   => Http::response(['status' => 'error'], 401),
                };
            },
        ]);
    }

    private function authHeaders(string $site, string $token): array
    {
        return [
            'Authorization' => 'Bearer ' . $token,
            'X-Social-Site' => $site,
        ];
    }

    public function test_api_separe_les_sites_et_modules_par_instance(): void
    {
        $this->seedInstances();

        $geo = $this->getJson('/utils/api?instance=geoventure')->assertOk()->json();
        $this->assertSame('https://geoventure.fr', $geo['site_url']);
        $this->assertSame('https://geoventure.fr', $geo['azauth']);
        $this->assertSame('https://map.geoventure.fr', $geo['map_url']);
        $this->assertTrue($geo['geoventure_features']);
        $this->assertTrue($geo['social_enabled']);

        $poke = $this->getJson('/utils/api?instance=pokeland')->assertOk()->json();
        $this->assertSame('https://pokeland.fr', $poke['site_url']);
        $this->assertSame('https://pokeland.fr', $poke['azauth']);
        $this->assertSame('https://pokeland.fr', $poke['news_url']);
        $this->assertSame('', $poke['map_url']);
        $this->assertSame('https://discord.gg/pokeland', $poke['discord_url']);
        $this->assertTrue($poke['has_own_site']);
        $this->assertFalse($poke['allow_fallback_account']);
        $this->assertFalse($poke['geoventure_features']);
        $this->assertFalse($poke['video_activate']);

        // Elandor sans site propre : jamais le site Geoventure dans site_url / news_url / map_url.
        $elandor = $this->getJson('/utils/api?instance=elandor')->assertOk()->json();
        $this->assertSame('', $elandor['site_url']);
        $this->assertSame('', $elandor['news_url']);
        $this->assertSame('', $elandor['map_url']);
        $this->assertFalse($elandor['has_own_site']);
        $this->assertTrue($elandor['allow_fallback_account']);
        $this->assertFalse($elandor['geoventure_features']);
    }

    public function test_launcher_content_et_annonces_isolent_les_instances(): void
    {
        $this->seedInstances();

        OptionsLauncherContent::create([
            'section' => 'shortcut', 'title' => 'Discord', 'url' => 'https://discord.gg/global', 'active' => true,
        ]);
        OptionsLauncherContent::create([
            'section' => 'shortcut', 'title' => 'Boutique Geo', 'url' => 'https://geoventure.fr/shop', 'active' => true,
        ]);
        OptionsLauncherContent::create([
            'section' => 'discover', 'title' => 'Fonde ton pays', 'url' => 'https://geoventure.fr/guide', 'active' => true,
        ]);
        OptionsLauncherContent::create([
            'section' => 'shortcut', 'instance_slug' => 'pokeland', 'title' => 'Pokédex', 'url' => 'https://pokeland.fr/pokedex', 'active' => true,
        ]);

        OptionsNotification::create(['type' => 'info', 'message' => 'Annonce globale', 'active' => true]);
        OptionsNotification::create(['type' => 'event', 'instance_slug' => 'geoventure', 'message' => 'Event Geo', 'active' => true]);
        OptionsNotification::create(['type' => 'event', 'instance_slug' => 'pokeland', 'message' => 'Tournoi Pokéland', 'active' => true]);

        $geoContent = $this->getJson('/utils/launcher-content?instance=geoventure')->assertOk()->json();
        $geoTitles = array_column($geoContent['shortcuts'], 'title');
        $this->assertContains('Boutique Geo', $geoTitles);
        $this->assertContains('Discord', $geoTitles);
        $this->assertNotContains('Pokédex', $geoTitles);

        $pokeContent = $this->getJson('/utils/launcher-content?instance=pokeland')->assertOk()->json();
        $pokeTitles = array_column($pokeContent['shortcuts'], 'title');
        $this->assertContains('Pokédex', $pokeTitles);
        $this->assertContains('Discord', $pokeTitles);
        $this->assertNotContains('Boutique Geo', $pokeTitles);
        $this->assertEmpty($pokeContent['discover']);

        $pokeNotifs = array_column($this->getJson('/utils/notifications?instance=pokeland')->assertOk()->json(), 'message');
        $this->assertContains('Annonce globale', $pokeNotifs);
        $this->assertContains('Tournoi Pokéland', $pokeNotifs);
        $this->assertNotContains('Event Geo', $pokeNotifs);
    }

    public function test_social_refuse_sites_non_autorises_et_jetons_invalides(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();

        $this->postJson('/utils/social/heartbeat')->assertStatus(401);
        $this->postJson('/utils/social/heartbeat', [], $this->authHeaders('https://evil.example', 'tok-alice'))
            ->assertStatus(403);
        $this->postJson('/utils/social/heartbeat', [], $this->authHeaders('https://geoventure.fr', 'bad-token'))
            ->assertStatus(401);
        $this->postJson('/utils/social/heartbeat', [], $this->authHeaders('https://geoventure.fr', 'tok-banned'))
            ->assertStatus(403);
    }

    public function test_cycle_complet_amis_presence_groupes_et_messages_inter_instances(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();

        $aliceHdr = $this->authHeaders('https://geoventure.fr', 'tok-alice');
        $bobHdr = $this->authHeaders('https://pokeland.fr', 'tok-bob');
        $charlieHdr = $this->authHeaders('https://geoventure.fr', 'tok-charlie');

        // 1. Heartbeats sur deux sites différents (Geoventure + Pokéland).
        $aliceHb = $this->postJson('/utils/social/heartbeat', [
            'activity_state'   => 'launcher',
            'current_instance' => 'geoventure',
            'custom_status'    => 'Prête pour un donjon',
        ], $aliceHdr)->assertOk()->json();
        $aliceId = $aliceHb['me']['id'];

        $bobHb = $this->postJson('/utils/social/heartbeat', [
            'activity_state'   => 'in_game',
            'current_instance' => 'pokeland',
            'current_channel'  => 'stable',
        ], $bobHdr)->assertOk()->json();
        $bobId = $bobHb['me']['id'];

        $charlieHb = $this->postJson('/utils/social/heartbeat', [
            'activity_state'   => 'launcher',
            'current_instance' => 'elandor',
        ], $charlieHdr)->assertOk()->json();
        $charlieId = $charlieHb['me']['id'];

        // 2. Recherche inter-instances : Alice trouve BobPoke (compte pokeland.fr).
        $search = $this->getJson('/utils/social/search?q=Bob', $aliceHdr)->assertOk()->json();
        $this->assertCount(1, $search['results']);
        $this->assertSame('pokeland.fr', $search['results'][0]['site_host']);

        // 3. Demande d'ami + acceptation.
        $this->postJson('/utils/social/friends/request', ['target_id' => $bobId], $aliceHdr)->assertStatus(201);
        $bobSnap = $this->postJson('/utils/social/heartbeat', [], $bobHdr)->assertOk()->json();
        $this->assertCount(1, $bobSnap['incoming_requests']);
        $reqId = $bobSnap['incoming_requests'][0]['friendship_id'];

        $this->postJson("/utils/social/friends/{$reqId}/accept", [], $bobHdr)->assertOk();

        // Alice voit Bob en jeu sur Pokéland.
        $aliceSnap = $this->postJson('/utils/social/heartbeat', [], $aliceHdr)->assertOk()->json();
        $this->assertCount(1, $aliceSnap['friends']);
        $this->assertSame('in_game', $aliceSnap['friends'][0]['status']);
        $this->assertSame('pokeland', $aliceSnap['friends'][0]['current_instance']);

        // 4. Messages privés : autorisés entre amis, refusés avec un inconnu (Charlie).
        $this->postJson('/utils/social/messages', [
            'channel' => 'dm', 'peer_id' => $charlieId, 'body' => 'Salut inconnu',
        ], $aliceHdr)->assertStatus(403);

        $this->postJson('/utils/social/messages', [
            'channel' => 'dm', 'peer_id' => $bobId, 'body' => 'On lance Pokéland ?',
        ], $aliceHdr)->assertStatus(201);

        $bobCheck = $this->postJson('/utils/social/heartbeat', [], $bobHdr)->assertOk()->json();
        $this->assertSame(1, $bobCheck['unread_dm_total']);

        $dms = $this->getJson("/utils/social/messages?channel=dm&peer_id={$aliceId}", $bobHdr)->assertOk()->json();
        $this->assertCount(1, $dms['messages']);
        $this->assertSame('On lance Pokéland ?', $dms['messages'][0]['body']);

        // Après lecture, compteur remis à 0.
        $bobAfterRead = $this->postJson('/utils/social/heartbeat', [], $bobHdr)->assertOk()->json();
        $this->assertSame(0, $bobAfterRead['unread_dm_total']);

        // 5. Groupe d'amis (Party) : création, invitation, acceptation, chat, lancement synchronisé, transfert, départ.
        $created = $this->postJson('/utils/social/parties', [
            'name'          => 'Escouade Shiny',
            'instance_slug' => 'pokeland',
            'channel'       => 'stable',
        ], $aliceHdr)->assertStatus(201)->json();
        $partyId = $created['snapshot']['party']['id'];
        $partyCode = $created['snapshot']['party']['code'];

        $this->postJson("/utils/social/parties/{$partyId}/invite", ['target_id' => $bobId], $aliceHdr)->assertOk();
        $this->postJson("/utils/social/parties/{$partyId}/accept", [], $bobHdr)->assertOk();

        // Charlie rejoint par le code.
        $this->postJson('/utils/social/parties/join-code', ['code' => $partyCode], $charlieHdr)->assertOk();

        // Chat de groupe.
        $this->postJson('/utils/social/messages', [
            'channel' => 'party', 'party_id' => $partyId, 'body' => 'Prêts ?',
        ], $bobHdr)->assertStatus(201);
        $partyMsgs = $this->getJson("/utils/social/messages?channel=party&party_id={$partyId}", $aliceHdr)->assertOk()->json();
        $this->assertCount(1, $partyMsgs['messages']);

        // Seul le chef peut lancer le groupe.
        $this->postJson("/utils/social/parties/{$partyId}/launch", [], $bobHdr)->assertStatus(403);
        $launch = $this->postJson("/utils/social/parties/{$partyId}/launch", ['instance_slug' => 'pokeland'], $aliceHdr)
            ->assertOk()->json();
        $this->assertNotEmpty($launch['launch_nonce']);

        // Exclusion de Charlie + départ d'Alice => Bob devient chef automatiquement.
        $this->postJson("/utils/social/parties/{$partyId}/kick", ['target_id' => $charlieId], $aliceHdr)->assertOk();
        $this->getJson("/utils/social/messages?channel=party&party_id={$partyId}", $charlieHdr)->assertStatus(403);

        $this->postJson("/utils/social/parties/{$partyId}/leave", [], $aliceHdr)->assertOk();
        $bobAfterLeave = $this->postJson('/utils/social/heartbeat', [], $bobHdr)->assertOk()->json();
        $this->assertTrue($bobAfterLeave['party']['is_leader']);

        // 6. Blocage : coupe l'amitié et empêche les DM / demandes.
        $this->postJson('/utils/social/friends/block', ['target_id' => $bobId], $aliceHdr)->assertOk();
        $this->postJson('/utils/social/friends/request', ['target_id' => $aliceId], $bobHdr)->assertStatus(403);
        $this->postJson('/utils/social/messages', [
            'channel' => 'dm', 'peer_id' => $aliceId, 'body' => 'Test bloqué',
        ], $bobHdr)->assertStatus(403);
    }

    public function test_routes_sociales_exemptees_de_csrf(): void
    {
        $mw = new \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken($this->app, $this->app['encrypter']);
        $this->assertContains('utils/social/*', $mw->getExcludedPaths());
    }

    public function test_pages_admin_serveurs_contenu_et_annonces_enregistrent_les_champs_instance(): void
    {
        $this->seedInstances();
        $admin = \App\Models\User::forceCreate([
            'name'     => 'super',
            'email'    => 'super@example.test',
            'password' => bcrypt('secret'),
            'is_admin' => true,
            'role'     => 'superadmin',
        ]);

        $this->actingAs($admin)->get('/admin/server')->assertOk()->assertSee('https://pokeland.fr');
        $this->actingAs($admin)->post('/admin/server/1002/edit', [
            'server_name'            => 'Pokéland',
            'server_ip'              => '82.64.91.24',
            'server_port'            => 2093,
            'instance_slug'          => 'pokeland',
            'site_url'               => 'https://pokeland-v2.fr',
            'azauth_url'             => 'https://pokeland-v2.fr',
            'discord_url'            => 'https://discord.gg/pokeland2',
            'allow_fallback_account' => '0',
            'geoventure_features'    => '0',
        ])->assertRedirect(route('admin.server'));

        $poke = OptionsServer::where('server_id', 1002)->firstOrFail();
        $this->assertSame('https://pokeland-v2.fr', $poke->site_url);
        $this->assertFalse($poke->allow_fallback_account);
        $this->assertFalse($poke->hasGeoventureFeatures());

        $this->actingAs($admin)->get('/admin/launcher-content')->assertOk();
        $this->actingAs($admin)->post('/admin/launcher-content', [
            'section'       => 'shortcut',
            'instance_slug' => 'pokeland',
            'title'         => 'Wiki Pokéland',
            'url'           => 'https://pokeland-v2.fr/wiki',
        ])->assertRedirect(route('admin.launcher-content'));
        $this->assertDatabaseHas('options_launcher_content', [
            'instance_slug' => 'pokeland',
            'title'         => 'Wiki Pokéland',
        ]);

        $this->actingAs($admin)->get('/admin/notifications')->assertOk();
        $this->actingAs($admin)->post('/admin/notifications', [
            'type'          => 'info',
            'instance_slug' => 'elandor',
            'message'       => 'Maintenance Elandor',
        ])->assertRedirect(route('admin.notifications'));
        $this->assertDatabaseHas('options_notifications', [
            'instance_slug' => 'elandor',
            'message'       => 'Maintenance Elandor',
        ]);
    }

    /** @return array{0: array, 1: int} en-têtes et identifiant social du joueur */
    private function player(string $token, string $site = 'https://geoventure.fr', array $state = []): array
    {
        $headers = $this->authHeaders($site, $token);
        $id = $this->postJson('/utils/social/heartbeat', $state, $headers)->assertOk()->json('me.id');

        return [$headers, $id];
    }

    private function befriend(array $a, array $b): void
    {
        $this->postJson('/utils/social/friends/request', ['target_id' => $b[1]], $a[0])->assertStatus(201);
        $this->postJson('/utils/social/friends/request', ['target_id' => $a[1]], $b[0])->assertOk()->assertJson(['accepted' => true]);
    }

    private function snapshot(array $p): array
    {
        return $this->postJson('/utils/social/heartbeat', [], $p[0])->assertOk()->json();
    }

    public function test_un_inconnu_ne_voit_jamais_la_presence(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $bob = $this->player('tok-bob', 'https://pokeland.fr', ['activity_state' => 'in_game', 'current_instance' => 'pokeland', 'custom_status' => 'seul ce soir']);
        $card = ['id', 'site_host', 'username', 'skin_url'];

        $row = $this->getJson('/utils/social/search?q=bob', $alice[0])->assertOk()->json('results.0');
        $this->assertSame([...$card, 'relation'], array_keys($row));

        // Demande en attente : toujours aucune présence, dans les deux sens.
        $this->postJson('/utils/social/friends/request', ['target_id' => $bob[1]], $alice[0])->assertStatus(201);
        $this->assertSame($card, array_keys($this->snapshot($alice)['outgoing_requests'][0]['profile']));
        $this->assertSame($card, array_keys($this->snapshot($bob)['incoming_requests'][0]['profile']));
        $this->assertArrayNotHasKey('account_key', $this->snapshot($alice)['me']);
    }

    public function test_recherche_avec_tiret_bas_et_caracteres_speciaux(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $this->player('tok-dave');
        $this->player('tok-charlie');

        $find = fn (string $q) => array_column($this->getJson('/utils/social/search?q=' . rawurlencode($q), $alice[0])->assertOk()->json('results'), 'username');
        $this->assertSame(['Jean_Mc'], $find('jean_'));
        $this->assertSame(['Jean_Mc'], $find('n_m'));
        $this->assertSame([], $find('%%'));
        $this->assertSame([], $find('__'));
        $this->assertSame([], $find('!_'));
    }

    public function test_refus_et_annulation_empechent_de_redemander_aussitot(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $charlie = $this->player('tok-charlie');
        $ask = fn ($from, $to) => $this->postJson('/utils/social/friends/request', ['target_id' => $to[1]], $from[0]);
        $decline = fn ($p, string $list) => $this->postJson('/utils/social/friends/' . $this->snapshot($p)[$list][0]['friendship_id'] . '/decline', [], $p[0])->assertOk();

        $ask($alice, $charlie)->assertStatus(201);
        $decline($charlie, 'incoming_requests');
        $this->assertSame([], $this->snapshot($alice)['outgoing_requests']);
        $ask($alice, $charlie)->assertStatus(429);
        $this->travel(6)->days();
        $ask($alice, $charlie)->assertStatus(429);
        $this->travel(2)->days();
        $ask($alice, $charlie)->assertStatus(201);
        $decline($alice, 'outgoing_requests');
        $ask($alice, $charlie)->assertStatus(429);
        // Celui qui avait refusé garde le droit de demander.
        $ask($charlie, $alice)->assertStatus(201);
        $this->assertCount(1, $this->snapshot($alice)['incoming_requests']);
    }

    public function test_un_exclu_ne_revient_ni_par_le_code_ni_en_quittant(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $charlie = $this->player('tok-charlie');
        $dave = $this->player('tok-dave');
        $this->befriend($alice, $charlie);
        $this->befriend($charlie, $dave);
        $party = $this->postJson('/utils/social/parties', [], $alice[0])->assertStatus(201)->json('snapshot.party');
        $join = fn ($p, string $code) => $this->postJson('/utils/social/parties/join-code', ['code' => $code], $p[0]);
        $join($charlie, $party['code'])->assertOk();

        $new = $this->postJson("/utils/social/parties/{$party['id']}/kick", ['target_id' => $charlie[1]], $alice[0])->assertOk()->json('snapshot.party');
        $this->assertNotSame($party['code'], $new['code']);
        $this->assertCount(1, $new['members']);
        $this->assertSame([], $new['invited']);
        $join($charlie, $party['code'])->assertStatus(404);
        $join($charlie, $new['code'])->assertStatus(403);
        $this->postJson("/utils/social/parties/{$party['id']}/leave", [], $charlie[0])->assertOk();
        $join($charlie, $new['code'])->assertStatus(403);

        // Le chef peut changer d'avis.
        $this->postJson("/utils/social/parties/{$party['id']}/invite", ['target_id' => $charlie[1]], $alice[0])->assertOk();
        $this->postJson("/utils/social/parties/{$party['id']}/accept", [], $charlie[0])->assertOk();
    }

    public function test_bloquer_separe_les_joueurs_du_groupe(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $charlie = $this->player('tok-charlie');
        $dave = $this->player('tok-dave');
        $party = $this->postJson('/utils/social/parties', [], $alice[0])->json('snapshot.party');
        foreach ([$charlie, $dave] as $p) {
            $this->postJson('/utils/social/parties/join-code', ['code' => $party['code']], $p[0])->assertOk();
        }
        // Le chef bloque : l'autre sort et n'écrit plus.
        $this->postJson('/utils/social/friends/block', ['target_id' => $charlie[1]], $alice[0])->assertOk();
        $this->postJson('/utils/social/messages', ['channel' => 'party', 'party_id' => $party['id'], 'body' => 'encore là'], $charlie[0])->assertStatus(403);
        $this->assertNull($this->snapshot($charlie)['party']);
        // Un membre bloque le chef : c'est lui qui part.
        $this->postJson('/utils/social/friends/block', ['target_id' => $alice[1]], $dave[0])->assertOk();
        $this->assertNull($this->snapshot($dave)['party']);
        $code = $this->snapshot($alice)['party']['code'];
        $this->postJson('/utils/social/parties/join-code', ['code' => $code], $dave[0])->assertStatus(403);
    }

    public function test_invitation_reservee_aux_amis_et_messages_depuis_l_arrivee(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $charlie = $this->player('tok-charlie');
        $party = $this->postJson('/utils/social/parties', [], $alice[0])->json('snapshot.party');
        $this->postJson("/utils/social/parties/{$party['id']}/invite", ['target_id' => $charlie[1]], $alice[0])->assertStatus(403);
        $this->assertSame([], $this->snapshot($charlie)['party_invites']);

        $say = fn (string $body) => $this->postJson('/utils/social/messages', ['channel' => 'party', 'party_id' => $party['id'], 'body' => $body], $alice[0])->assertStatus(201);
        $say('avant');
        $this->travel(5)->seconds();
        $this->postJson('/utils/social/parties/join-code', ['code' => $party['code']], $charlie[0])->assertOk();
        $say('après');
        $seen = $this->getJson("/utils/social/messages?channel=party&party_id={$party['id']}", $charlie[0])->assertOk()->json('messages');
        $this->assertSame(['après'], array_column($seen, 'body'));
    }

    public function test_non_lus_d_un_ami_retire_et_homonymes(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $bob = $this->player('tok-bob', 'https://pokeland.fr');
        $this->befriend($alice, $bob);
        $this->postJson('/utils/social/messages', ['channel' => 'dm', 'peer_id' => $alice[1], 'body' => 'coucou'], $bob[0])->assertStatus(201);
        $this->assertSame(1, $this->snapshot($alice)['unread_dm_total']);
        $this->deleteJson("/utils/social/friends/{$bob[1]}", [], $alice[0])->assertOk()->assertJsonPath('snapshot.unread_dm_total', 0);

        $this->player('tok-geobob');
        $this->postJson('/utils/social/friends/request', ['username' => 'bobpoke'], $alice[0])->assertStatus(409)->assertJsonCount(2, 'choices');
        $this->postJson('/utils/social/friends/request', ['username' => 'bobpoke', 'site_host' => 'pokeland.fr'], $alice[0])->assertStatus(201);
    }

    public function test_panne_du_site_et_absence_de_session(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $this->postJson('/utils/social/heartbeat', [], $this->authHeaders('https://geoventure.fr', 'tok-panne'))->assertStatus(503);

        $response = $this->postJson('/utils/social/heartbeat', [], $this->authHeaders('https://geoventure.fr', 'tok-alice'))->assertOk();
        $this->assertSame([], $response->headers->getCookies());

        // Vérifié il y a dix minutes, puis site en panne : le joueur garde ses amis.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('', 500)]);
        $this->travel(10)->minutes();
        $this->postJson('/utils/social/heartbeat', [], $this->authHeaders('https://geoventure.fr', 'tok-alice'))->assertOk();
        $this->travel(2)->hours();
        $this->postJson('/utils/social/heartbeat', [], $this->authHeaders('https://geoventure.fr', 'tok-alice'))->assertStatus(503);
    }

    public function test_signalement_interrupteur_et_purge(): void
    {
        $this->seedInstances();
        $this->fakeAzuriomVerify();
        $alice = $this->player('tok-alice');
        $bob = $this->player('tok-bob', 'https://pokeland.fr');
        $charlie = $this->player('tok-charlie');
        $this->befriend($alice, $bob);
        $id = $this->postJson('/utils/social/messages', ['channel' => 'dm', 'peer_id' => $alice[1], 'body' => 'insulte <b>x</b>'], $bob[0])->json('message.id');

        $this->postJson("/utils/social/messages/{$id}/report", [], $charlie[0])->assertStatus(404);
        $this->postJson("/utils/social/messages/{$id}/report", [], $bob[0])->assertStatus(404);
        $this->postJson("/utils/social/messages/{$id}/report", [], $alice[0])->assertOk();
        $this->postJson("/utils/social/messages/{$id}/report", [], $alice[0])->assertOk();
        $this->assertDatabaseCount('social_reports', 1);

        $make = fn (string $role) => \App\Models\User::forceCreate(['name' => $role, 'email' => $role . '@example.test', 'password' => bcrypt('secret'), 'is_admin' => true, 'role' => $role]);
        $super = $make('superadmin');
        $this->get('/admin/social')->assertRedirect();
        $this->actingAs($super)->get('/admin/social')->assertOk()->assertSee('insulte &lt;b&gt;x&lt;/b&gt;', false)->assertSee('BobPoke');
        $report = \App\Models\SocialReport::firstOrFail();
        $this->actingAs($super)->patch("/admin/social/reports/{$report->id}", ['erase' => 1])->assertRedirect(route('admin.social'));
        $this->assertDatabaseMissing('social_messages', ['id' => $id]);
        $this->assertSame('closed', $report->fresh()->status);

        $this->actingAs($make('moderator'))->patch('/admin/social/toggle')->assertStatus(403);
        $this->actingAs($super)->patch('/admin/social/toggle')->assertRedirect(route('admin.social'));
        $this->assertFalse($this->getJson('/utils/api?instance=geoventure')->json('social_enabled'));
        $this->postJson('/utils/social/heartbeat', [], $alice[0])->assertStatus(503)->assertJson(['disabled' => true]);
        $this->actingAs($super)->patch('/admin/social/toggle');

        $this->postJson('/utils/social/messages', ['channel' => 'dm', 'peer_id' => $alice[1], 'body' => 'vieux'], $bob[0])->assertStatus(201);
        $this->travel(31)->days();
        $this->postJson('/utils/social/messages', ['channel' => 'dm', 'peer_id' => $alice[1], 'body' => 'neuf'], $bob[0])->assertStatus(201);
        $this->artisan('social:purge')->assertSuccessful();
        $this->assertSame(['neuf'], \App\Models\SocialMessage::pluck('body')->all());
        $this->assertCount(1, $this->snapshot($alice)['friends']);
    }
}
