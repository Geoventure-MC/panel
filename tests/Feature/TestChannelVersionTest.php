<?php

namespace Tests\Feature;

use App\Models\OptionsServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Version de Minecraft et loader propres au canal Test : sans effet sur le canal Stable. */
class TestChannelVersionTest extends TestCase
{
    use RefreshDatabase;

    private const FORGE = ['1.20.1', 'forge', '1.20.1-47.4.23', true];
    private const NEO = ['26.3', 'neoForge', '26.3.0.119', true];
    private const NEO_FIELDS = ['test_minecraft_version' => '26.3', 'test_loader_type' => 'neoForge', 'test_loader_build_version' => '26.3.0.119'];

    private function server(array $over = []): void
    {
        OptionsServer::create($over + [
            'server_id' => 1000, 'instance_slug' => 'geoventure', 'server_name' => 'Geoventure', 'server_ip' => '127.0.0.1', 'server_port' => '2085',
            'type' => 'minecraft', 'minecraft_version' => '1.20.1', 'loader_type' => 'forge', 'loader_build_version' => '1.20.1-47.4.23',
            'loader_activation' => true, 'channel' => 'both', 'test_port' => '2090', 'is_default' => true,
        ]);
    }

    private function config(string $query): array
    {
        $r = $this->getJson('/utils/api' . $query)->assertOk()->json();

        return [$r['game_version'], $r['loader']['type'], $r['loader']['build'], (bool) $r['loader']['enable']];
    }

    public function test_sans_reglage_le_canal_test_suit_le_stable(): void
    {
        $this->server();
        $this->assertSame(self::FORGE, $this->config('?instance=geoventure&channel=test'));
    }

    public function test_le_canal_test_a_sa_version_et_le_stable_ne_bouge_pas(): void
    {
        $this->server(self::NEO_FIELDS);
        $this->assertSame(self::NEO, $this->config('?instance=geoventure&channel=test'));
        $this->assertSame(self::NEO, $this->config('?channel=test'));
        $this->assertSame(self::FORGE, $this->config('?instance=geoventure'));
        $servers = $this->getJson('/utils/api?instance=geoventure&channel=test')->json('servers');
        $this->assertSame('1.20.1', $servers[0]['minecraft_version']);
    }

    public function test_un_reglage_incomplet_est_ignore(): void
    {
        $this->server(['test_minecraft_version' => '26.3']);
        $this->assertSame(self::FORGE, $this->config('?instance=geoventure&channel=test'));
    }

    public function test_la_page_admin_affiche_et_enregistre_la_version_test(): void
    {
        $this->server();
        $admin = User::factory()->create(['is_admin' => true]);
        $form = ['server_name' => 'Geoventure', 'server_ip' => '127.0.0.1', 'server_port' => 2085, 'instance_slug' => 'geoventure', 'channel' => 'both',
            'minecraft_version' => '1.20.1', 'loader_type' => 'forge', 'loader_build_version' => '1.20.1-47.4.23', 'test_port' => 2090];
        $url = route('admin.server.edit', 1000);

        $this->actingAs($admin)->post($url, $form + ['test_minecraft_version' => '26.3'])->assertSessionHasErrors('test_loader_type');
        $this->actingAs($admin)->post($url, $form + self::NEO_FIELDS)->assertSessionHasNoErrors();
        $this->assertSame(self::NEO, $this->config('?instance=geoventure&channel=test'));
        $this->assertSame(self::FORGE, $this->config('?instance=geoventure'));
        $this->actingAs($admin)->get(route('admin.server'))->assertOk()->assertSee('26.3.0.119');
    }
}
