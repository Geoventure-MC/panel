<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTwoFactorPassed;
use App\Models\AuditLog;
use App\Models\LauncherDiagnostic;
use App\Models\OptionsIgnore;
use App\Models\User;
use App\Support\ModpackExplorer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Export du journal, secours 2FA, identifiant court des diagnostics et explorateur des dossiers ignorés. */
class AdminToolsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private ?string $tmp = null;

    protected function tearDown(): void
    {
        if ($this->tmp !== null) {
            // Les liens d'abord, pour ne jamais effacer au travers.
            foreach ([$this->tmp . '/storage/app/public/data/sortie', $this->tmp . '/storage/app/public/data/elandor/sortie'] as $link) {
                if (file_exists($link)) {
                    PHP_OS_FAMILY === 'Windows' && !is_link($link) ? @rmdir($link) : @unlink($link);
                }
            }
            File::deleteDirectory($this->tmp);
        }
        parent::tearDown();
    }

    private function user(string $role = 'superadmin', bool $twoFactor = false, bool $admin = true, string $name = 'Admin'): User
    {
        $u = new User();
        $u->forceFill([
            'name' => $name, 'email' => Str::random(8) . '@example.test', 'password' => 'mot-de-passe-essai',
            'is_admin' => $admin, 'role' => $role,
            'totp_secret' => $twoFactor ? self::SECRET : null,
            'totp_recovery_codes' => $twoFactor ? '[]' : null,
        ])->save();

        return $u;
    }

    private function passed(User $u): static
    {
        return $this->actingAs($u)->withSession([EnsureTwoFactorPassed::SESSION_KEY => $u->id]);
    }

    // ---- Export du journal d'audit ----

    private function csv(string $query = ''): array
    {
        $response = $this->get('/admin/audit/export.csv' . $query)->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, substr($response->streamedContent(), 3));
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, null, ';', '"', '')) !== false) {
            $rows[] = $row;
        }

        return $rows;
    }

    public function test_l_export_suit_les_filtres_et_neutralise_les_formules(): void
    {
        $mod = $this->user('moderator', name: '=HYPERLINK("x")');
        $other = $this->user(name: 'Autre');
        AuditLog::create(['user_id' => $mod->id, 'action' => 'essai.a', 'target' => '+1', 'ip' => '@ip', 'changes' => ['x' => 'a\\";=2']]);
        AuditLog::create(['user_id' => $mod->id, 'action' => 'essai.b', 'target' => '-2']);
        AuditLog::create(['user_id' => $other->id, 'action' => 'essai.a']);

        $this->passed($mod);
        $rows = $this->csv('?action=essai.a&user_id=' . $mod->id);
        $this->assertCount(2, $rows);
        $this->assertCount(7, $rows[1]);
        [, , $user, $action, $target, $details, $ip] = $rows[1];
        $this->assertSame(["'=HYPERLINK(\"x\")", 'essai.a', "'+1", "'@ip"], [$user, $action, $target, $ip]);
        $this->assertSame(['x' => 'a\\";=2'], json_decode($details, true));
        $this->assertSame(1, AuditLog::where('action', 'audit.export')->count());
        $this->assertSame(4, AuditLog::count(), 'aucune purge');
    }

    public function test_l_export_lit_par_lots_sans_perdre_de_ligne(): void
    {
        $u = $this->user();
        DB::table('audit_logs')->insert(array_map(
            fn ($i) => ['user_id' => $u->id, 'action' => 'essai.lot', 'created_at' => now(), 'updated_at' => now()],
            range(1, 1201)
        ));
        $this->passed($u);
        // En-tête + 1201 lignes, sans la trace de l'export lui-même.
        $this->assertCount(1202, $this->csv());
    }

    public function test_l_export_est_refuse_sans_acces_au_journal(): void
    {
        $this->get('/admin/audit/export.csv')->assertRedirect(route('login'));
        $this->actingAs($this->user(admin: false))->get('/admin/audit/export.csv')->assertForbidden();
        $this->actingAs($this->user(twoFactor: true))->get('/admin/audit/export.csv')->assertRedirect(route('two-factor.challenge'));
        $this->assertSame(0, AuditLog::count());
    }

    // ---- Secours 2FA et bandeau ----

    private function reset2fa(User $target, array $data = ['confirm' => '1'])
    {
        return $this->post('/admin/users/two-factor/reset/' . $target->id, $data);
    }

    public function test_un_super_admin_remet_a_zero_la_2fa_d_un_autre(): void
    {
        $target = $this->user('moderator', true);
        $this->passed($this->user())->get('/admin/users')->assertOk()->assertSee('two-factor/reset/' . $target->id);
        $this->reset2fa($target)->assertRedirect(route('admin.users'))->assertSessionHas('success');
        $this->assertNull($target->fresh()->totp_secret);
        $this->assertNull($target->fresh()->totp_recovery_codes);
        $log = AuditLog::sole();
        $this->assertSame('security.2fa.reset', $log->action);
        $this->assertStringEndsWith('#' . $target->id, $log->target);
        $this->assertStringNotContainsString(self::SECRET, json_encode($log->getAttributes()));
    }

    public function test_un_secret_illisible_peut_quand_meme_etre_retire(): void
    {
        $target = $this->user('moderator', true);
        DB::table('users')->where('id', $target->id)->update(['totp_secret' => 'illisible']);
        $this->passed($this->user())->get('/admin/users')->assertOk();
        $this->reset2fa($target)->assertSessionHas('success');
        $this->assertFalse($target->fresh()->hasTwoFactor());
    }

    public function test_jamais_son_propre_compte_ni_sans_confirmation(): void
    {
        $me = $this->user(twoFactor: true);
        $target = $this->user(twoFactor: true);
        $this->passed($me)->get('/admin/users')->assertOk()->assertDontSee('two-factor/reset/' . $me->id);
        $this->reset2fa($me)->assertSessionHas('error');
        $this->reset2fa($target, [])->assertSessionHasErrors('confirm');
        $this->reset2fa($this->user())->assertSessionHas('error');
        $this->assertTrue($me->fresh()->hasTwoFactor());
        $this->assertTrue($target->fresh()->hasTwoFactor());
        $this->assertSame(0, AuditLog::where('action', 'security.2fa.reset')->count());
    }

    public function test_la_remise_a_zero_est_refusee_aux_autres(): void
    {
        $target = $this->user(twoFactor: true);
        $this->reset2fa($target)->assertRedirect(route('login'));
        $this->actingAs($this->user(admin: false));
        $this->reset2fa($target)->assertForbidden();
        $this->actingAs($this->user('moderator'));
        $this->reset2fa($target)->assertForbidden();
        $this->actingAs($this->user(twoFactor: true));
        $this->reset2fa($target)->assertRedirect(route('two-factor.challenge'));
        $this->assertTrue($target->fresh()->hasTwoFactor());
    }

    public function test_le_bandeau_ne_concerne_que_le_super_admin_sans_2fa(): void
    {
        $banner = __('messages.two_factor.banner');
        $link = 'href="' . route('admin.two-factor.index') . '" class="alert-link"';

        $this->passed($this->user())->get('/admin/audit')->assertOk()->assertSee($banner)->assertSee($link, false);
        $this->get('/admin/two-factor')->assertOk()->assertDontSee($banner);
        $this->passed($this->user('moderator'))->get('/admin/audit')->assertOk()->assertDontSee($banner);
        $this->passed($this->user(twoFactor: true))->get('/admin/audit')->assertOk()->assertDontSee($banner);
    }

    // ---- Diagnostics ----

    private function send(array $extra, string $report = "Joueur : Bob\n"): LauncherDiagnostic
    {
        $this->postJson('/utils/diagnostic', ['report' => $report] + $extra)->assertOk()->assertExactJson(['ok' => true]);

        return LauncherDiagnostic::orderByDesc('id')->firstOrFail();
    }

    public function test_l_identifiant_court_est_facultatif(): void
    {
        $this->assertSame('GV-AB12-9ZZ0', $this->send(['short_id' => 'GV-AB12-9ZZ0'])->short_id);
        $this->assertNull($this->send([])->short_id);
        $this->assertNull($this->send(['short_id' => ['GV-AB12-9ZZ0']])->short_id);
    }

    public function test_un_identifiant_mal_forme_est_ignore(): void
    {
        foreach (['gv-ab12-9zz0', 'GV-AB12-9ZZ0X', '<script>'] as $bad) {
            $this->assertNull($this->send(['short_id' => $bad])->short_id, $bad);
        }
    }

    public function test_les_adresses_ip_sont_masquees_et_le_reste_garde(): void
    {
        $kept = "[12:00:05] heure\nMAC aa:bb:cc:dd:ee:ff\nList::add et Foo::bad\nforge-47.2.0.1 jei-1.20.1-15.2.0.27.jar\nJava 17.0.8 pilote 31.0.15.4601\n";
        $report = "Serveur 51.38.12.7:25565 puis /192.168.1.20.\nIPv6 2001:db8:85a3::8a2e:370:7334: délai\n[fe80::1%12] ::1 ::ffff:10.0.0.1\nIP:2a01:e0a:1:2:3:4:5:6\n" . $kept;

        $stored = $this->send([], $report)->report;

        $this->assertStringContainsString("Serveur [ip]:25565 puis /[ip].\nIPv6 [ip]: délai\n[[ip]%12] [ip] [ip]\n", $stored);
        $this->assertStringContainsString(rtrim($kept), $stored);
        foreach (['51.38', '192.168', '2001:db8', 'fe80', '10.0.0.1'] as $ip) {
            $this->assertStringNotContainsString($ip, $stored);
        }
    }

    public function test_le_masquage_reste_rapide_sur_une_entree_hostile(): void
    {
        $start = microtime(true);
        foreach ([str_repeat('a:', 150_000) . 'g', str_repeat(':', 300_000) . 'g', str_repeat('1.', 150_000)] as $text) {
            $this->assertNotSame('', \App\Http\Controllers\api\DiagnosticController::maskIps($text));
        }
        $this->assertLessThan(3, microtime(true) - $start);
    }

    public function test_recherche_par_identifiant_meme_traite(): void
    {
        LauncherDiagnostic::create(['report' => 'x', 'summary' => 'Alice', 'short_id' => 'GV-AAAA-1111', 'handled' => true]);
        LauncherDiagnostic::create(['report' => 'x', 'summary' => 'Carole', 'short_id' => 'GV-BBBB-2222']);
        LauncherDiagnostic::create(['report' => 'x', 'summary' => 'Denis']);
        $this->passed($this->user('moderator'));

        $this->get('/admin/diagnostics?q=gv-aaaa-1111')->assertOk()->assertSee('Alice')->assertSee('GV-AAAA-1111')->assertDontSee('Carole');
        $this->get('/admin/diagnostics?q=BBBB')->assertOk()->assertSee('Carole')->assertDontSee('Denis');
        // La recherche partielle garde le filtre « à traiter ».
        $this->get('/admin/diagnostics?q=AAAA')->assertOk()->assertDontSee('Alice');
        $this->get('/admin/diagnostics/' . LauncherDiagnostic::where('summary', 'Carole')->value('id'))->assertOk()->assertSee('GV-BBBB-2222');
    }

    // ---- Explorateur des dossiers ignorés ----

    private function modpack(): string
    {
        $this->tmp = sys_get_temp_dir() . '/panel-essai-' . Str::random(10);
        $data = $this->tmp . '/storage/app/public/data';
        foreach (['config/jei', 'mods', 'test/config', 'elandor'] as $dir) {
            File::ensureDirectoryExists($data . '/' . $dir);
        }
        File::put($data . '/options.txt', 'x');
        File::ensureDirectoryExists($this->tmp . '/dehors/secret');
        $this->app->useStoragePath($this->tmp . '/storage');

        return $data;
    }

    private function sync(array $listed, array $checked = [], array $extra = [])
    {
        return $this->post('/admin/ignore/folders', ['listed' => $listed, 'checked' => $checked] + $extra);
    }

    public function test_l_explorateur_liste_les_dossiers_et_coche_les_ignores(): void
    {
        $this->modpack();
        OptionsIgnore::create(['folder_name' => 'config/jei/']);
        OptionsIgnore::create(['folder_name' => 'saisi-a-la-main']);
        $this->passed($this->user());

        $this->assertSame(['config', 'elandor', 'mods', 'test'], ModpackExplorer::folders('', '')['paths']);
        $this->assertSame(['test/config'], ModpackExplorer::folders('', 'test')['paths']);
        $this->assertSame(['config'], ModpackExplorer::folders('test', '')['paths']);
        $this->get('/admin/ignore')->assertOk()->assertSee('value="config"', false)->assertDontSee('options.txt" id', false);
        $this->get('/admin/ignore?dossier=config')->assertOk()->assertSee('value="config/jei" id="dir-0" checked', false);
    }

    public function test_les_cases_ajoutent_et_retirent_seulement_ce_qui_etait_affiche(): void
    {
        $this->modpack();
        OptionsIgnore::create(['folder_name' => 'mods']);
        OptionsIgnore::create(['folder_name' => 'saisi-a-la-main']);
        OptionsIgnore::create(['folder_name' => 'elandor']);
        $this->passed($this->user());

        // « elandor » n'était pas affiché ; « invente » n'existe pas.
        $this->sync(['config', 'mods', 'invente'], ['config', 'invente'])->assertRedirect(route('admin.ignore'))->assertSessionHas('success');

        $this->assertEqualsCanonicalizing(['config', 'saisi-a-la-main', 'elandor'], OptionsIgnore::pluck('folder_name')->all());
        $log = AuditLog::sole();
        $this->assertSame('ignore.explorer', $log->action);
        $this->assertSame(['ajoutes' => ['config'], 'retires' => ['mods']], $log->changes);

        $this->sync(['config'], ['config'], ['racine' => 'test'])->assertRedirect(route('admin.ignore', ['racine' => 'test']));
        $this->assertSame(1, OptionsIgnore::where('folder_name', 'config')->count());
    }

    public function test_aucun_chemin_ne_sort_du_modpack(): void
    {
        $data = $this->modpack();
        $this->passed($this->user());

        foreach ([['', '..'], ['', 'config/../..'], ['', '/etc'], ['', 'config\\..\\..'], ['..', ''], ['config', ''], ['', 'absent'], ['', 'options.txt']] as [$root, $dir]) {
            $this->assertNull(ModpackExplorer::folders($root, $dir), "$root|$dir");
            $query = http_build_query(['racine' => $root, 'dossier' => $dir]);
            $this->get('/admin/ignore?' . $query)->assertNotFound();
            $this->sync(['dehors'], ['dehors'], ['racine' => $root, 'dossier' => $dir])->assertNotFound();
        }
        $this->assertSame(0, OptionsIgnore::count());
    }

    public function test_un_lien_sortant_n_est_ni_liste_ni_ouvert(): void
    {
        $data = $this->modpack();
        $target = $this->tmp . '/dehors';
        $link = $data . '/sortie';
        if (!@symlink($target, $link) && PHP_OS_FAMILY === 'Windows') {
            exec('cmd /c mklink /J ' . escapeshellarg(str_replace('/', '\\', $link)) . ' ' . escapeshellarg(str_replace('/', '\\', $target)) . ' 2>NUL');
        }
        clearstatcache();
        if (!is_dir($link . '/secret')) {
            $this->markTestSkipped('Impossible de créer un lien sur ce poste.');
        }

        $this->assertNotContains('sortie', ModpackExplorer::folders('', '')['paths']);
        $this->assertNull(ModpackExplorer::folders('', 'sortie'));
        $this->passed($this->user())->get('/admin/ignore?dossier=sortie')->assertNotFound();
    }

    public function test_l_explorateur_est_reserve_aux_super_admins(): void
    {
        $this->modpack();
        $this->sync(['config'], ['config'])->assertRedirect(route('login'));
        foreach ([$this->user(admin: false), $this->user('moderator')] as $u) {
            $this->actingAs($u);
            $this->get('/admin/ignore?dossier=config')->assertForbidden();
            $this->sync(['config'], ['config'])->assertForbidden();
        }
        $this->actingAs($this->user(twoFactor: true));
        $this->sync(['config'], ['config'])->assertRedirect(route('two-factor.challenge'));
        $this->assertSame(0, OptionsIgnore::count());
    }
}
