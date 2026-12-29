<?php

namespace Modules\SkyOps\Tests;

use App\Models\Enums\PirepState;
use App\Models\Pirep;
use App\Models\PirepFieldValue;
use Modules\SkyOps\Helpers\SkyOpsHelper;
use Modules\SkyOps\Services\PirepService;
use Tests\TestCase;

/**
 * Network filter on the PIREP list: "OFFLINE" must find the same flights the list shows as OFFLINE
 * (SkyOpsHelper::network): no network field, or the field says OFFLINE.
 * Uses the phpVMS test case (fresh in-memory database). Run from the phpVMS root:
 *   vendor/bin/phpunit <path>/SkyOps/tests/NetworkFilterTest.php
 */
class NetworkFilterTest extends TestCase
{
    /** @var array<string, string|int> label => pirep id */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Load SkyOps from THIS repository, not the copy under phpvms/modules.
        $basis = dirname(__DIR__);
        spl_autoload_register(static function (string $klasse) use ($basis): void {
            if (str_starts_with($klasse, 'Modules\\SkyOps\\')) {
                $datei = $basis.'/'.str_replace('\\', '/', substr($klasse, strlen('Modules\\SkyOps\\'))).'.php';
                if (is_file($datei)) {
                    require_once $datei;
                }
            }
        }, true, true);

        foreach (['ohne_feld' => null, 'offline' => 'OFFLINE', 'offline_klein' => ' offline ', 'leer' => '', 'none' => 'NONE', 'vatsim' => 'VATSIM', 'vatsim_klein' => ' vatsim', 'ivao' => 'IVAO'] as $label => $value) {
            $pirep = Pirep::factory()->create(['state' => PirepState::ACCEPTED, 'created_at' => now()]);
            if ($value !== null) {
                PirepFieldValue::create(['pirep_id' => $pirep->id, 'name' => 'Network Online', 'slug' => 'network-online', 'value' => $value, 'source' => 1]);
            }
            $this->ids[$label] = $pirep->id;
        }
    }

    /** Ids of our test flights the filter returns, as labels. */
    private function gefunden(string $network): array
    {
        $seite = (new PirepService())->getCompletedFlights(['network' => $network, 'from' => now()->toDateString(), 'to' => now()->toDateString()]);
        $treffer = collect($seite->items())->pluck('id')->map(fn ($id) => (string) $id)->all();

        return array_keys(array_filter($this->ids, fn ($id) => in_array((string) $id, $treffer, true)));
    }

    public function test_offline_findet_fehlendes_feld_und_ausdrueckliches_offline(): void
    {
        $this->assertSame(['ohne_feld', 'offline', 'offline_klein', 'leer'], $this->gefunden('OFFLINE'));
    }

    public function test_filter_offline_deckt_sich_mit_der_anzeige(): void
    {
        $anzeige = [];
        foreach ($this->ids as $label => $id) {
            $anzeige[$label] = SkyOpsHelper::network(Pirep::with('field_values')->find($id));
        }
        $this->assertSame(array_keys(array_filter($anzeige, fn ($n) => $n === 'OFFLINE')), $this->gefunden('OFFLINE'));
    }

    public function test_auswahlliste_hat_jedes_netz_einmal_und_keinen_leeren_eintrag(): void
    {
        \Illuminate\Support\Facades\Cache::forget('skyops.filter_options');
        $this->assertSame(['IVAO', 'NONE', 'OFFLINE', 'VATSIM'], (new PirepService())->getFilterOptions()['networks']->all());
    }

    public function test_netzfilter_vergleichen_wie_die_anzeige(): void
    {
        $this->assertSame(['vatsim', 'vatsim_klein'], $this->gefunden('VATSIM'));
        $this->assertSame(['none'], $this->gefunden('NONE'));
        $this->assertSame(['ivao'], $this->gefunden('IVAO'));
    }
}
