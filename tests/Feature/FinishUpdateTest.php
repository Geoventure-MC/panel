<?php

namespace Tests\Feature;

use App\Updates\FinishUpdate;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Après une mise à jour interrompue, la première page crée les tables manquantes. */
class FinishUpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir() . '/panel-fin-maj-' . bin2hex(random_bytes(6));
        foreach (['app', 'logs', 'framework/views', 'framework/cache/data'] as $dir) {
            mkdir("$this->storage/$dir", 0755, true);
        }
        $this->app->useStoragePath($this->storage);
        // Comme si la mise à jour s'était arrêtée avant ses migrations.
        Schema::drop('ui_layouts');
        DB::table('migrations')->where('migration', 'like', '%create_ui_layouts_table')->delete();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->deleteDirectory($this->storage);
        parent::tearDown();
    }

    public function test_la_premiere_page_termine_la_mise_a_jour(): void
    {
        file_put_contents("$this->storage/installed", 'x');
        $this->getJson('/utils/api')->assertOk()->assertJsonPath('ui_layout', null);
        $this->assertTrue(Schema::hasTable('ui_layouts'));
        $this->assertSame(json_decode(file_get_contents(base_path('package.json')))->version, file_get_contents("$this->storage/app/version-terminee"));

        // Déjà terminée : plus rien n'est relancé.
        Schema::drop('ui_layouts');
        (new FinishUpdate())->run();
        $this->assertFalse(Schema::hasTable('ui_layouts'));
        // Même sans la table, le launcher reçoit sa configuration.
        $this->getJson('/utils/api')->assertOk()->assertJsonPath('ui_layout', null);
    }

    public function test_rien_avant_l_installation(): void
    {
        (new FinishUpdate())->run();
        $this->assertFalse(Schema::hasTable('ui_layouts'));
        $this->assertFileDoesNotExist("$this->storage/app/version-terminee");
    }

    public function test_un_echec_n_est_pas_repete_a_chaque_page(): void
    {
        file_put_contents("$this->storage/installed", 'x');
        file_put_contents("$this->storage/app/version-terminee.verrou", (string) time());
        (new FinishUpdate())->run();
        $this->assertFalse(Schema::hasTable('ui_layouts'));
        file_put_contents("$this->storage/app/version-terminee.verrou", (string) (time() - 120));
        (new FinishUpdate())->run();
        $this->assertTrue(Schema::hasTable('ui_layouts'));
    }
}
