<?php

namespace Database\Seeders;

use App\Models\Color;
use App\Models\Department;
use App\Models\ProductionStage;
use App\Models\Size;
use Illuminate\Database\Seeder;

class ProductionSeeder extends Seeder
{
    /**
     * Seeds the default process-stage catalogue. Idempotent (updateOrCreate by name), so it is
     * safe to re-run on existing installs; renames/extra stages made in the UI survive because
     * only these canonical names are touched.
     */
    public function run(): void
    {
        $stages = [
            // name                  sort  own    sewing_sub  complete_sub
            ['Cutting',               10,  true,  true,   false],
            ['Sewing',                20,  true,  false,  false],
            ['Subcontract Receipt',   25,  false, true,   true],
            ['Quality Check',         30,  true,  false,  false],
            ['Finishing',             40,  true,  true,   false],
            ['Final QC',              50,  true,  true,   false],
            ['Packing',               60,  true,  true,   true],
            ['Shipment',              70,  true,  true,   true],
        ];

        foreach ($stages as [$name, $sort, $own, $sewingSub, $completeSub]) {
            ProductionStage::updateOrCreate(['name' => $name], [
                'sort_order' => $sort,
                'applies_to_own' => $own,
                'applies_to_sewing_sub' => $sewingSub,
                'applies_to_complete_sub' => $completeSub,
                // Packing output is what sits in finished-goods stock, ready to ship.
                'is_finished_goods' => $name === 'Packing',
                'is_active' => true,
            ]);
        }

        $this->seedCatalog();
    }

    private function seedCatalog(): void
    {
        foreach (['Mens', 'Womens', 'Boys', 'Girls', 'Kids'] as $name) {
            Department::updateOrCreate(['name' => $name], ['is_active' => true]);
        }

        $sizes = [['S', 'Small', 10], ['M', 'Medium', 20], ['L', 'Large', 30], ['XL', 'Extra Large', 40], ['XXL', 'Double Extra Large', 50]];
        foreach ($sizes as [$code, $name, $sort]) {
            Size::updateOrCreate(['code' => $code], ['name' => $name, 'sort_order' => $sort, 'is_active' => true]);
        }

        foreach (['Red', 'Green', 'White', 'Blue', 'Black'] as $name) {
            Color::updateOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
