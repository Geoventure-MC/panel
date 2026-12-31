<?php

namespace App\Models;

use App\Support\LauncherLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Versions de l'apparence du launcher. Une seule ligne « brouillon » (réécrite à chaque enregistrement) ; chaque
 * publication ajoute une ligne « test » ou « stable », ce qui fait l'historique. data vide = apparence d'origine.
 */
class UiLayout extends Model
{
    public const DRAFT = 'brouillon';
    public const TEST = 'test';
    public const STABLE = 'stable';

    /** Versions publiées gardées dans l'historique. */
    public const KEEP = 40;

    protected $table = 'ui_layouts';
    protected $fillable = ['cible', 'data', 'user_id', 'note'];
    protected $casts = ['data' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function latestFor(string $cible): ?self
    {
        return static::where('cible', $cible)->orderByDesc('id')->first();
    }

    /** Apparence envoyée au launcher ; null = celle d'origine. Le canal Test suit le Stable tant qu'il n'a rien de plus récent. */
    public static function published(string $channel): ?array
    {
        try {
            $row = $channel === self::TEST
                ? static::whereIn('cible', [self::TEST, self::STABLE])->orderByDesc('id')->first()
                : static::latestFor(self::STABLE);

            return $row?->data ? LauncherLayout::normalize($row->data) : null;
        } catch (\Throwable $e) {
            // La décoration ne doit jamais empêcher le launcher de lire sa configuration (table absente, donnée abîmée).
            report($e);

            return null;
        }
    }

    public static function publish(string $cible, ?array $data, ?int $userId, string $note = ''): self
    {
        $row = static::create(['cible' => $cible, 'data' => $data, 'user_id' => $userId, 'note' => $note]);

        // La version en ligne de chaque canal n'est jamais effacée, même ancienne.
        $live = array_filter([static::latestFor(self::STABLE)?->id, static::latestFor(self::TEST)?->id]);
        $keep = static::where('cible', '!=', self::DRAFT)->orderByDesc('id')->limit(self::KEEP)->pluck('id')->merge($live);
        static::where('cible', '!=', self::DRAFT)->whereNotIn('id', $keep)->delete();

        return $row;
    }
}
