<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTwoFactorPassed;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SsoClient;
use App\Support\Totp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Double authentification et journal d'audit de l'administration.
 * Base SQLite EN MÉMOIRE, forcée ici : ces tests n'ouvrent jamais la base du `.env`.
 */
class AdminProtectionTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'app.cipher' => 'AES-256-CBC',
            'database.connections.essai' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'essai',
            'session.driver' => 'array',
        ]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
        DB::purge('essai');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('password')->nullable();
            $t->boolean('is_admin')->default(true);
            $t->string('role')->default('superadmin');
            $t->text('totp_secret')->nullable();
            $t->text('totp_recovery_codes')->nullable();
            $t->unsignedBigInteger('sso_id')->nullable();
            $t->string('sso_uuid')->nullable();
            $t->timestamp('sso_linked_at')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action');
            $t->string('target')->nullable();
            $t->json('changes')->nullable();
            $t->string('ip')->nullable();
            $t->timestamps();
        });

        $group = ['web', 'auth', 'admin', '2fa', 'audit'];
        Route::middleware($group)->group(function () {
            Route::get('/essai/page', fn () => 'page');
            Route::post('/essai/{cible}/muet', fn () => back())->name('essai.muet');
            Route::post('/essai/ecrit', function () {
                AuditLog::record('essai.ecrit');

                return back();
            })->name('essai.ecrit');
            Route::post('/essai/refuse', fn () => back()->withErrors(['x' => 'non']))->name('essai.refuse');
            Route::post('/essai/fichiers', fn () => response()->json(['result' => ['status' => request('verdict')]]))->name('fm.delete');
        });
        Route::getRoutes()->refreshNameLookups();
    }

    private function user(bool $twoFactor): User
    {
        $u = new User();
        $u->forceFill([
            'name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'mot-de-passe-essai', 'is_admin' => true, 'role' => 'superadmin',
            'sso_id' => 7,
            'totp_secret' => $twoFactor ? self::SECRET : null,
            'totp_recovery_codes' => $twoFactor ? json_encode([Hash::make('ABCDE-FGHIJ')]) : null,
        ])->save();

        return $u;
    }

    private function passed(User $u): static
    {
        return $this->actingAs($u)->withSession([EnsureTwoFactorPassed::SESSION_KEY => $u->id]);
    }

    public function test_une_session_sans_code_n_ouvre_aucune_page(): void
    {
        $u = $this->user(true);
        $this->actingAs($u)->get('/essai/page')->assertRedirect(route('two-factor.challenge'))
            ->assertSessionHas('2fa_challenge_user_id', $u->id);
        $this->actingAs($u)->getJson('/essai/page')->assertForbidden();
        $this->actingAs($u)->get('/admin')->assertRedirect(route('two-factor.challenge'));
        $this->actingAs($u)->get('/file-manager/initialize')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_un_compte_sans_double_authentification_n_est_pas_gene(): void
    {
        $this->actingAs($this->user(false))->get('/essai/page')->assertOk();
    }

    public function test_le_code_d_un_autre_compte_ne_suffit_pas(): void
    {
        $u = $this->user(true);
        $this->actingAs($u)->withSession([EnsureTwoFactorPassed::SESSION_KEY => $u->id + 1])
            ->get('/essai/page')->assertRedirect(route('two-factor.challenge'));
    }

    public function test_un_code_de_secours_ouvre_puis_ne_resert_plus(): void
    {
        $u = $this->user(true);
        $this->withSession(['2fa_challenge_user_id' => $u->id])->post('/two-factor', ['code' => 'ABCDE-FGHIJ'])->assertRedirect('/admin');
        $this->get('/essai/page')->assertOk();
        $this->assertSame('[]', $u->fresh()->totp_recovery_codes);
    }

    public function test_un_mauvais_code_ne_donne_rien(): void
    {
        $u = $this->user(true);
        $this->withSession(['2fa_challenge_user_id' => $u->id])->post('/two-factor', ['code' => 'FAUX'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertFalse(Totp::verify(self::SECRET, 'FAUX'));
    }

    public function test_le_mot_de_passe_mene_au_code(): void
    {
        $u = $this->user(true);
        $this->post('/login', ['email' => $u->email, 'password' => 'mot-de-passe-essai'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
    }

    public function test_la_connexion_par_le_site_demande_aussi_le_code(): void
    {
        $u = $this->user(true);
        $this->sso();
        $this->withSession(['sso_state' => 'etat'])->get('/auth/sso/callback?state=etat&code=abc')->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->post('/two-factor', ['code' => 'ABCDE-FGHIJ'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($u);
    }

    public function test_la_connexion_par_le_site_reste_directe_sans_double_authentification(): void
    {
        $u = $this->user(false);
        $this->sso();
        $this->withSession(['sso_state' => 'etat'])->get('/auth/sso/callback?state=etat&code=abc')->assertRedirect('/admin');
        $this->assertAuthenticatedAs($u);
    }

    private function sso(): void
    {
        $this->mock(SsoClient::class, function ($m) {
            $m->shouldReceive('isConfigured')->andReturn(true);
            $m->shouldReceive('exchange')->andReturn(['user' => ['id' => 7, 'name' => 'Admin', 'email' => 'admin@example.test', 'is_admin' => true], 'ticket' => 't']);
        });
    }

    public function test_une_modification_muette_laisse_une_trace_sans_valeur(): void
    {
        $this->passed($this->user(true))->post('/essai/42/muet', ['mot_de_passe' => 'tres-secret'])->assertRedirect();
        $log = AuditLog::sole();
        $this->assertSame('auto.essai.muet', $log->action);
        $this->assertSame(['route' => ['cible' => '42'], 'champs' => ['mot_de_passe']], $log->changes);
        $this->assertStringNotContainsString('tres-secret', json_encode($log->getAttributes()));
    }

    public function test_pas_de_double_ligne_ni_de_trace_pour_une_lecture_ou_un_refus(): void
    {
        $this->passed($this->user(true));
        $this->post('/essai/ecrit')->assertRedirect();
        $this->assertSame(['essai.ecrit'], AuditLog::pluck('action')->all());
        $this->get('/essai/page')->assertOk();
        $this->post('/essai/refuse')->assertRedirect();
        $this->assertSame(1, AuditLog::count());
    }

    public function test_le_gestionnaire_de_fichiers_note_les_chemins_et_ignore_les_echecs(): void
    {
        $this->passed($this->user(true));
        $this->post('/essai/fichiers', ['verdict' => 'danger', 'disk' => 'data', 'items' => [['path' => 'mods/a.jar', 'type' => 'file']]])->assertOk();
        $this->assertSame(0, AuditLog::count());
        $this->post('/essai/fichiers', ['verdict' => 'success', 'disk' => 'data', 'items' => [['path' => 'mods/a.jar', 'type' => 'file']],
            'files' => [UploadedFile::fake()->create('b.jar', 1)]])->assertOk();
        $log = AuditLog::sole();
        $this->assertSame('files.delete', $log->action);
        $this->assertSame(['mods/a.jar', 'b.jar'], $log->changes['fichiers']);
    }

    public function test_toutes_les_routes_d_administration_sont_couvertes(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if ($uri !== 'admin' && !str_starts_with($uri, 'admin/') && !str_starts_with($uri, 'file-manager')) {
                continue;
            }
            $middleware = $route->gatherMiddleware();
            $this->assertContains('2fa', $middleware, $uri);
            if (array_diff($route->methods(), ['GET', 'HEAD'])) {
                $this->assertContains('audit', $middleware, $uri);
            }
        }
    }
}
