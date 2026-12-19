<?php

namespace Modules\Pedagogie\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Models\Niveau;

class NiveauSeeder extends Seeder
{
    public function run(): void
    {
        $premierCycle = Cycle::where('code', 'premier')->firstOrFail();
        $secondCycle = Cycle::where('code', 'second')->firstOrFail();

        $niveaux = [
            ['code' => '6e', 'libelle' => 'Sixième', 'ordre' => 1, 'cycle_id' => $premierCycle->id, 'palier_orientation' => null],
            ['code' => '5e', 'libelle' => 'Cinquième', 'ordre' => 2, 'cycle_id' => $premierCycle->id, 'palier_orientation' => '5e'],
            ['code' => '4e', 'libelle' => 'Quatrième', 'ordre' => 3, 'cycle_id' => $premierCycle->id, 'palier_orientation' => null],
            ['code' => '3e', 'libelle' => 'Troisième', 'ordre' => 4, 'cycle_id' => $premierCycle->id, 'palier_orientation' => '3e'],
            ['code' => '2nde', 'libelle' => 'Seconde', 'ordre' => 5, 'cycle_id' => $secondCycle->id, 'palier_orientation' => null],
            ['code' => '1ere', 'libelle' => 'Première', 'ordre' => 6, 'cycle_id' => $secondCycle->id, 'palier_orientation' => null],
            ['code' => 'tle', 'libelle' => 'Terminale', 'ordre' => 7, 'cycle_id' => $secondCycle->id, 'palier_orientation' => 'terminale'],
        ];

        foreach ($niveaux as $niveau) {
            Niveau::updateOrCreate(
                ['code' => $niveau['code']],
                $niveau + ['actif' => true]
            );
        }
    }
}
