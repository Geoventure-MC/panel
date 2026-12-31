<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\UiLayout;
use App\Models\User;
use App\Support\LauncherLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** UI Studio : seul le contenu prévu atteint le launcher, et rien n'est publié sans geste explicite. */
class UiStudioTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'superadmin'): User
    {
        return User::factory()->create(['is_admin' => true, 'role' => $role]);
    }

    private function layout(array $over = []): array
    {
        return array_replace_recursive(json_decode(json_encode(LauncherLayout::normalize(null)), true), $over);
    }

    private function live(string $channel = 'stable'): ?array
    {
        return $this->getJson("/utils/api?channel=$channel")->assertOk()->json('ui_layout');
    }

    public function test_sans_publication_le_launcher_garde_son_apparence(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/ui-studio/save', ['layout' => $this->layout(['theme' => ['accent' => '#38bdf8']])])->assertOk();
        $this->assertNull($this->live());
        $this->assertNull($this->live('test'));
        $this->assertSame(1, UiLayout::count());
    }

    public function test_test_puis_stable_puis_retour_a_l_origine(): void
    {
        $this->actingAs($this->admin());
        $this->postJson('/admin/ui-studio/publish', ['cible' => 'test', 'layout' => $this->layout(['theme' => ['accent' => '#38bdf8']])])->assertOk();
        $this->assertNull($this->live());
        $this->assertSame('#38bdf8', $this->live('test')['theme']['accent']);

        $this->postJson('/admin/ui-studio/publish', ['cible' => 'stable', 'layout' => $this->layout(['theme' => ['accent' => '#86d36b']]), 'note' => 'v1'])->assertOk()
            ->assertJsonPath('versions.0.en_ligne', true)->assertJsonPath('versions.1.en_ligne', false);
        $this->assertSame('#86d36b', $this->live()['theme']['accent']);
        $this->assertSame('#86d36b', $this->live('test')['theme']['accent']);

        $old = UiLayout::where('note', 'v1')->value('id');
        $this->postJson('/admin/ui-studio/reset', ['cible' => 'stable'])->assertOk();
        $this->assertNull($this->live());
        $this->getJson("/admin/ui-studio/version/$old")->assertOk()->assertJsonPath('layout.theme.accent', '#86d36b');
        $this->assertNull($this->live());
        $this->assertTrue(AuditLog::where('action', 'ui_studio.publish.stable')->exists());
    }

    public function test_contenu_inattendu_jete(): void
    {
        $clean = LauncherLayout::normalize($this->layout([
            'theme' => ['accent' => 'red;}', 'image' => 'http://exemple.fr/a.png', 'radius' => 900, 'font' => 'x'],
            'home' => ['hidden' => ['serveur', 'video', 'inconnu'], 'zones' => ['haut' => ['c_abcd1234', 'inconnu', 'video', 'video']]],
            'nav' => ['hidden' => ['console', 'settings', 'home']],
            'texts' => ['play' => str_repeat('é', 40), 'autre' => 'x'],
            'blocks' => [
                'c_abcd1234' => ['title' => "A\u{202E}B", 'url' => 'javascript:alert(1)', 'button' => 'x', 'image' => 'https://u:p@exemple.fr/a.png'],
                '<b>' => ['title' => 'x'],
            ],
            'pages' => [['id' => 'p_abcd1234', 'title' => 'Règles', 'blocks' => ['video', 'c_abcd1234']]],
        ]));
        $this->assertNull($clean['theme']['accent']);
        $this->assertNull($clean['theme']['image']);
        $this->assertSame(28, $clean['theme']['radius']);
        $this->assertSame('poppins', $clean['theme']['font']);
        $this->assertSame(['video'], $clean['home']['hidden']);
        $this->assertSame(['console'], $clean['nav']['hidden']);
        $this->assertSame(14, mb_strlen($clean['texts']->play));
        $this->assertObjectNotHasProperty('autre', $clean['texts']);
        $blocks = (array) $clean['blocks'];
        $this->assertSame(['c_abcd1234'], array_keys($blocks));
        $this->assertSame('AB', $blocks['c_abcd1234']['title']);
        $this->assertNull($blocks['c_abcd1234']['url']);
        $this->assertNull($blocks['c_abcd1234']['image']);
        $this->assertSame([], $clean['pages'][0]['blocks']); // déjà placé sur l'accueil
        $placed = array_merge(...array_values($clean['home']['zones']));
        $this->assertCount(count(array_unique($placed)), $placed);
        foreach (array_merge(...array_values(LauncherLayout::DEFAULT_ZONES)) as $id) {
            $this->assertContains($id, $placed);
        }
    }

    public function test_couleurs_illisibles_refusees_a_la_publication(): void
    {
        $this->actingAs($this->admin());
        foreach ([['bg' => '#ffffff'], ['text' => '#333333'], ['accent' => '#10182a']] as $theme) {
            $this->postJson('/admin/ui-studio/publish', ['cible' => 'stable', 'layout' => $this->layout(['theme' => $theme])])->assertStatus(422);
        }
        $this->postJson('/admin/ui-studio/publish', ['cible' => 'ailleurs', 'layout' => $this->layout()])->assertStatus(422);
        $this->postJson('/admin/ui-studio/save', ['layout' => ['version' => 2]])->assertStatus(422);
        $this->assertSame([], LauncherLayout::problems($this->layout()));
        $this->assertSame(0, UiLayout::count());
    }

    public function test_reserve_aux_super_administrateurs(): void
    {
        $this->get('/admin/ui-studio')->assertRedirect();
        $this->actingAs($this->admin('moderator'));
        $this->getJson('/admin/ui-studio')->assertForbidden();
        $this->postJson('/admin/ui-studio/publish', ['cible' => 'stable', 'layout' => $this->layout()])->assertForbidden();
    }

    public function test_page_et_image(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());
        $this->get('/admin/ui-studio')->assertOk()->assertSee('window.STUDIO', false)->assertSee('/launcher-preview/ui-layout.js', false);
        $this->postJson('/admin/ui-studio/image', ['image' => UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')])->assertStatus(422);
        $png = UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $url = $this->postJson('/admin/ui-studio/image', ['image' => $png])->assertOk()->json('url');
        $this->assertStringStartsWith('https://', $url);
        $this->assertCount(1, Storage::disk('public')->allFiles('ui-studio'));
    }

    public function test_l_historique_garde_la_version_en_ligne(): void
    {
        $id = UiLayout::publish(UiLayout::STABLE, $this->layout(), null)->id;
        for ($i = 0; $i < UiLayout::KEEP + 5; $i++) {
            UiLayout::publish(UiLayout::TEST, null, null);
        }
        $this->assertNotNull(UiLayout::find($id));
        $this->assertSame(UiLayout::KEEP + 1, UiLayout::count());
    }

    /** Les règles du launcher (copie servie à l'aperçu) et celles du panel doivent rester d'accord. */
    public function test_memes_regles_que_le_launcher(): void
    {
        $js = file_get_contents(public_path('launcher-preview/ui-layout.js'));
        foreach (LauncherLayout::DEFAULT_ZONES as $zone => $ids) {
            $this->assertStringContainsString("$zone: ['" . implode("', '", $ids) . "']", $js);
        }
        foreach (LauncherLayout::TEXTS as $key => $max) {
            $this->assertStringContainsString("$key: $max", $js);
        }
        foreach (LauncherLayout::BASE as $key => $color) {
            $this->assertStringContainsString("$key: '$color'", $js);
        }
        $this->assertStringContainsString("NAV_HIDEABLE = ['" . implode("', '", LauncherLayout::NAV_HIDEABLE) . "']", $js);
        $this->assertStringContainsString('blocks: ' . LauncherLayout::MAX_BLOCKS . ', pages: ' . LauncherLayout::MAX_PAGES . ', pageBlocks: ' . LauncherLayout::MAX_PAGE_BLOCKS, $js);
    }
}
