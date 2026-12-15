<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckModulePermission;
use App\Models\User;
use App\Models\WeldingChecksheet;
use App\Models\WeldingChecksheetType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WeldingChecksheetDuplicateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_store_populates_first_letter_code_as_a(): void
    {
        $type = $this->createType();

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->post(route('welding-checksheets.store'), $this->payload($type, [
                'letter_code' => '',
            ]))
            ->assertRedirect(route('welding-checksheets.index'));

        $this->assertDatabaseHas('welding_checksheets', [
            'checksheet_type_id' => $type->id,
            'item_code' => 'WELD-001',
            'production_date' => '2026-08-12',
            'machine_no' => 'M-01',
            'job_number' => 'JOB-100',
            'letter_code' => 'A',
        ]);
    }

    public function test_store_increments_letter_code_for_same_record_keys(): void
    {
        $type = $this->createType();
        $this->createChecksheet($type, ['letter_code' => 'A']);
        $this->createChecksheet($type, ['letter_code' => 'B']);

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->post(route('welding-checksheets.store'), $this->payload($type, [
                'letter_code' => '',
            ]))
            ->assertRedirect(route('welding-checksheets.index'));

        $this->assertDatabaseHas('welding_checksheets', [
            'checksheet_type_id' => $type->id,
            'item_code' => 'WELD-001',
            'production_date' => '2026-08-12',
            'machine_no' => 'M-01',
            'job_number' => 'JOB-100',
            'letter_code' => 'C',
        ]);
    }

    public function test_next_letter_code_is_scoped_to_same_record_keys(): void
    {
        $type = $this->createType();
        $this->createChecksheet($type, ['letter_code' => 'A']);
        $this->createChecksheet($type, [
            'letter_code' => 'Z',
            'machine_no' => 'M-02',
        ]);

        $response = $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->getJson(route('welding-checksheets.next-letter-code', [
                'checksheet_type_id' => $type->id,
                'item_code' => 'WELD-001',
                'production_date' => '2026-08-12',
                'machine_no' => 'M-01',
                'job_number' => 'JOB-100',
            ]));

        $response->assertOk()->assertJson([
            'letter_code' => 'B',
        ]);
    }

    public function test_duplicate_form_preserves_samples_and_assigns_next_letter_code(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type, ['letter_code' => 'A', 'prod_qty' => 100, 'quantity' => 50]);
        $source->samples()->create([
            'check_item_key' => 'appearance',
            'check_item_label' => 'Appearance',
            'requirement_text' => 'No visible defect',
            'sample_values' => ['P', '/', 'P', '', 'P'],
            'sort_order' => 0,
        ]);

        $response = $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->get(route('welding-checksheets.duplicate', $source));

        $response->assertOk();

        $props = $response->viewData('page')['props'];
        $this->assertSame('duplicate', $props['formMode']);
        $this->assertSame($source->id, $props['sourceChecksheetId']);
        $this->assertSame('B', $props['checksheet']['letter_code']);
        $this->assertSame('next_letter', $props['duplicateSequenceMode']);
        $this->assertSame(100, $props['checksheet']['prod_qty']);
        $this->assertSame(50, $props['checksheet']['quantity']);
        $this->assertSame('', $props['checksheet']['job_number']);
        $this->assertSame('JOB-100', $props['sourceJobNumber']);
        $this->assertSame(['P', '/', 'P', '', 'P'], $props['checksheet']['samples'][0]['sample_values']);
    }

    public function test_next_letter_copies_share_a_sequence_across_job_numbers(): void
    {
        $type = $this->createType();
        $first = $this->createChecksheet($type, ['letter_code' => 'A']);
        $source = $this->createChecksheet($type, ['letter_code' => 'B']);
        $this->createChecksheet($type, ['letter_code' => 'Z', 'job_number' => 'UNRELATED']);
        $this->withoutMiddleware(CheckModulePermission::class)->actingAs(User::factory()->create());

        $payload = $this->payload($type, [
            'duplicate_sequence_mode' => 'next_letter',
            'source_checksheet_id' => $source->id,
            'job_number' => 'JOB-200',
            'letter_code' => 'A',
            'material_fields' => ['material_lot' => 'MAT-2', 'rubber_lot' => 'RUB-1'],
        ]);
        $this->post(route('welding-checksheets.store'), $payload)->assertSessionHasNoErrors();
        $copy = WeldingChecksheet::query()->whereBelongsTo($type, 'type')->where('job_number', 'JOB-200')->sole();
        $this->assertSame('C', $copy->letter_code);

        $this->post(route('welding-checksheets.store'), array_replace($payload, [
            'source_checksheet_id' => $first->id,
            'job_number' => 'JOB-300',
            'material_fields' => ['material_lot' => 'MAT-3', 'rubber_lot' => 'RUB-1'],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('welding_checksheets', [
            'checksheet_type_id' => $type->id,
            'job_number' => 'JOB-300',
            'letter_code' => 'D',
            'letter_sequence_id' => $copy->letter_sequence_id,
        ]);

        $this->post(route('welding-checksheets.store'), array_replace($payload, [
            'source_checksheet_id' => $copy->id,
            'job_number' => 'JOB-400',
            'material_fields' => ['material_lot' => 'MAT-4', 'rubber_lot' => 'RUB-1'],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('welding_checksheets', [
            'checksheet_type_id' => $type->id,
            'job_number' => 'JOB-400',
            'letter_code' => 'E',
            'letter_sequence_id' => $copy->letter_sequence_id,
        ]);
    }

    public function test_next_letter_preview_and_save_skip_destination_collisions(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type, ['letter_code' => 'Z']);
        $this->createChecksheet($type, ['letter_code' => 'AA', 'job_number' => 'JOB-200']);
        $this->withoutMiddleware(CheckModulePermission::class)->actingAs(User::factory()->create());

        $this->getJson(route('welding-checksheets.next-letter-code', [
            'checksheet_type_id' => $type->id,
            'item_code' => 'WELD-001',
            'production_date' => '2026-08-12',
            'machine_no' => 'M-01',
            'source_checksheet_id' => $source->id,
            'job_number' => 'JOB-200',
        ]))->assertOk()->assertJson(['letter_code' => 'AB']);

        $this->createChecksheet($type, ['letter_code' => 'AB', 'job_number' => 'JOB-200']);
        $this->post(route('welding-checksheets.store'), $this->payload($type, [
            'duplicate_sequence_mode' => 'next_letter',
            'source_checksheet_id' => $source->id,
            'job_number' => 'JOB-200',
            'letter_code' => 'AB',
            'material_fields' => ['material_lot' => 'MAT-2', 'rubber_lot' => 'RUB-1'],
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('welding_checksheets', [
            'checksheet_type_id' => $type->id,
            'job_number' => 'JOB-200',
            'letter_code' => 'AC',
        ]);
    }

    public function test_next_letter_requires_the_job_number_even_when_a_lot_number_changes(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type);
        $this->withoutMiddleware(CheckModulePermission::class)->actingAs(User::factory()->create());

        foreach (['', '   '] as $jobNumber) {
            $this->post(route('welding-checksheets.store'), $this->payload($type, [
                'duplicate_sequence_mode' => 'next_letter',
                'source_checksheet_id' => $source->id,
                'job_number' => $jobNumber,
                'material_fields' => ['material_lot' => 'MAT-2', 'rubber_lot' => 'RUB-1'],
            ]))->assertSessionHasErrors(['job_number' => 'Enter the Job Number for this run.']);
        }

        $this->assertDatabaseMissing('welding_checksheets', ['checksheet_type_id' => $type->id, 'letter_code' => 'B']);
    }

    public function test_duplicate_form_can_keep_same_letter_and_clear_job_number_only(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type, [
            'letter_code' => 'A',
            'job_number' => 'JOB-100',
            'prod_qty' => 100,
        ]);

        $response = $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->get(route('welding-checksheets.duplicate', [
                'welding_checksheet' => $source,
                'sequence_mode' => 'same_letter_new_run',
            ]));

        $response->assertOk();

        $props = $response->viewData('page')['props'];
        $this->assertSame('duplicate', $props['formMode']);
        $this->assertSame('same_letter_new_run', $props['duplicateSequenceMode']);
        $this->assertSame($source->id, $props['sourceChecksheetId']);
        $this->assertSame('A', $props['checksheet']['letter_code']);
        $this->assertSame('', $props['checksheet']['job_number']);
        $this->assertSame(100, $props['checksheet']['prod_qty']);
        $this->assertEquals([
            'material_lot' => 'MAT-1',
            'rubber_lot' => 'RUB-1',
        ], $props['checksheet']['material_fields']);
        $this->assertSame('JOB-100', $props['sourceJobNumber']);
        $this->assertSame(100, $props['sourceProdQty']);
        $this->assertSame('A', $props['sourceLetterCode']);
    }

    #[DataProvider('unchangedNextLetterLots')]
    public function test_next_letter_store_requires_a_new_lot_number_or_a_quantity_change_without_lot_fields(array $overrides, bool $hasMaterialFields = true): void
    {
        $type = $this->createType();
        if (! $hasMaterialFields) {
            $type->update(['material_fields' => []]);
        }
        $source = $this->createChecksheet($type, [
            'letter_code' => 'A',
            'quantity' => 50,
        ]);
        $sourceAttributes = $source->refresh()->getAttributes();
        $payload = $this->payload($type, array_merge([
            'letter_code' => 'B',
            'quantity' => 50,
            'duplicate_sequence_mode' => 'next_letter',
            'source_checksheet_id' => $source->id,
        ], $overrides));
        $errors = $hasMaterialFields
            ? ['material_fields' => 'Enter at least one new Material Lot Number before continuing.']
            : ['quantity' => 'Change the Lot Quantity before continuing.'];

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->post(route('welding-checksheets.store'), $payload)
            ->assertSessionHasErrors($errors);

        $this->assertDatabaseMissing('welding_checksheets', [
            'checksheet_type_id' => $type->id,
            'letter_code' => 'B',
        ]);
        $this->assertSame($sourceAttributes, $source->fresh()->getAttributes());
    }

    public static function unchangedNextLetterLots(): array
    {
        return [
            'neither changed' => [[]],
            'equivalent numeric quantity' => [['quantity' => '50']],
            'quantity only with configured lots' => [['quantity' => 51]],
            'job number only' => [['job_number' => 'JOB-200']],
            'cleared lot does not count' => [[
                'material_fields' => ['material_lot' => '', 'rubber_lot' => 'RUB-1'],
            ]],
            'whitespace-only lot edits' => [[
                'material_fields' => ['material_lot' => ' MAT-1 ', 'rubber_lot' => ' RUB-1 '],
            ]],
            'unconfigured lot does not count' => [[
                'material_fields' => [
                    'material_lot' => 'MAT-1',
                    'rubber_lot' => 'RUB-1',
                    'unconfigured_lot' => 'NEW',
                ],
            ]],
            'no configured fields' => [['material_fields' => ['unconfigured_lot' => 'NEW']], false],
        ];
    }

    #[DataProvider('changedNextLetterLots')]
    public function test_next_letter_store_accepts_a_new_lot_number_or_a_quantity_change_without_lot_fields(array $overrides, bool $hasMaterialFields = true): void
    {
        $type = $this->createType();
        if (! $hasMaterialFields) {
            $type->update(['material_fields' => []]);
        }
        $source = $this->createChecksheet($type, [
            'letter_code' => 'A',
            'quantity' => 50,
        ]);
        $sourceAttributes = $source->refresh()->getAttributes();
        $payload = $this->payload($type, array_merge([
            'letter_code' => 'B',
            'quantity' => 50,
            'duplicate_sequence_mode' => 'next_letter',
            'source_checksheet_id' => $source->id,
        ], $overrides));

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->post(route('welding-checksheets.store'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('welding-checksheets.index'));

        $copy = WeldingChecksheet::query()
            ->where('checksheet_type_id', $type->id)
            ->where('letter_code', 'B')
            ->sole();
        $this->assertSame($payload['quantity'], $copy->quantity);
        $this->assertEquals($payload['material_fields'], $copy->material_fields);
        $this->assertSame($payload['samples'][0]['sample_values'], $copy->samples->sole()->sample_values);
        $this->assertSame($sourceAttributes, $source->fresh()->getAttributes());
    }

    public static function changedNextLetterLots(): array
    {
        return [
            'one material lot only' => [[
                'material_fields' => ['material_lot' => 'MAT-2', 'rubber_lot' => 'RUB-1'],
            ]],
            'both changed' => [[
                'quantity' => 51,
                'material_fields' => ['material_lot' => 'MAT-2', 'rubber_lot' => 'RUB-1'],
            ]],
            'quantity with no configured fields' => [['quantity' => 51, 'material_fields' => []], false],
        ];
    }

    public function test_same_letter_new_run_store_reuses_letter_with_new_job_number_and_copied_prod_qty(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type, [
            'letter_code' => 'A',
            'job_number' => 'JOB-100',
            'prod_qty' => 100,
        ]);

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->post(route('welding-checksheets.store'), $this->payload($type, [
                'letter_code' => 'A',
                'job_number' => 'JOB-200',
                'prod_qty' => 100,
                'duplicate_sequence_mode' => 'same_letter_new_run',
                'source_checksheet_id' => $source->id,
            ]))
            ->assertRedirect(route('welding-checksheets.index'));

        $this->assertDatabaseHas('welding_checksheets', [
            'checksheet_type_id' => $type->id,
            'item_code' => 'WELD-001',
            'production_date' => '2026-08-12',
            'machine_no' => 'M-01',
            'letter_code' => 'A',
            'job_number' => 'JOB-200',
            'prod_qty' => 100,
        ]);
    }

    public function test_same_letter_new_run_store_requires_changed_job_number(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type, [
            'letter_code' => 'A',
            'job_number' => 'JOB-100',
            'prod_qty' => 100,
        ]);

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->from(route('welding-checksheets.duplicate', [
                'welding_checksheet' => $source,
                'sequence_mode' => 'same_letter_new_run',
            ]))
            ->post(route('welding-checksheets.store'), $this->payload($type, [
                'letter_code' => 'A',
                'job_number' => 'JOB-100',
                'prod_qty' => 100,
                'duplicate_sequence_mode' => 'same_letter_new_run',
                'source_checksheet_id' => $source->id,
            ]))
            ->assertSessionHasErrors(['job_number'])
            ->assertSessionDoesntHaveErrors(['prod_qty']);
    }

    public function test_same_letter_new_run_store_requires_job_number(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type, [
            'letter_code' => 'A',
            'job_number' => 'JOB-100',
            'prod_qty' => 100,
        ]);

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->from(route('welding-checksheets.duplicate', [
                'welding_checksheet' => $source,
                'sequence_mode' => 'same_letter_new_run',
            ]))
            ->post(route('welding-checksheets.store'), $this->payload($type, [
                'letter_code' => 'A',
                'job_number' => '',
                'prod_qty' => 100,
                'duplicate_sequence_mode' => 'same_letter_new_run',
                'source_checksheet_id' => $source->id,
            ]))
            ->assertSessionHasErrors(['job_number'])
            ->assertSessionDoesntHaveErrors(['prod_qty']);
    }

    public function test_same_letter_new_run_store_requires_same_production_date(): void
    {
        $type = $this->createType();
        $source = $this->createChecksheet($type, [
            'letter_code' => 'A',
            'job_number' => 'JOB-100',
            'prod_qty' => 100,
        ]);

        $this->withoutMiddleware(CheckModulePermission::class)
            ->actingAs(User::factory()->create())
            ->from(route('welding-checksheets.duplicate', [
                'welding_checksheet' => $source,
                'sequence_mode' => 'same_letter_new_run',
            ]))
            ->post(route('welding-checksheets.store'), $this->payload($type, [
                'production_date' => '2026-08-13',
                'letter_code' => 'A',
                'job_number' => 'JOB-200',
                'prod_qty' => 150,
                'duplicate_sequence_mode' => 'same_letter_new_run',
                'source_checksheet_id' => $source->id,
            ]))
            ->assertSessionHasErrors(['production_date']);
    }

    private function createType(): WeldingChecksheetType
    {
        return WeldingChecksheetType::create([
            'key' => 'test_welding',
            'name' => 'Test Welding',
            'material_fields' => [
                ['key' => 'material_lot', 'label' => 'Material Lot'],
                ['key' => 'rubber_lot', 'label' => 'Rubber Lot'],
            ],
            'check_items' => [
                ['key' => 'appearance', 'label' => 'Appearance', 'requirement_text' => 'No visible defect'],
            ],
            'is_active' => true,
        ]);
    }

    private function payload(WeldingChecksheetType $type, array $overrides = []): array
    {
        return array_merge([
            'checksheet_type_id' => $type->id,
            'item_code' => 'WELD-001',
            'item_name' => 'Welding Part',
            'production_date' => '2026-08-12',
            'machine_no' => 'M-01',
            'letter_code' => null,
            'prod_qty' => 100,
            'job_number' => 'JOB-100',
            'material_fields' => [
                'material_lot' => 'MAT-1',
                'rubber_lot' => 'RUB-1',
            ],
            'samples' => [
                [
                    'check_item_key' => 'appearance',
                    'check_item_label' => 'Appearance',
                    'requirement_text' => 'No visible defect',
                    'sort_order' => 0,
                    'sample_values' => ['P', 'P', 'P', 'P', 'P'],
                ],
            ],
        ], $overrides);
    }

    private function createChecksheet(WeldingChecksheetType $type, array $overrides = []): WeldingChecksheet
    {
        return WeldingChecksheet::create(array_merge([
            'checksheet_type_id' => $type->id,
            'item_code' => 'WELD-001',
            'item_name' => 'Welding Part',
            'production_date' => '2026-08-12',
            'machine_no' => 'M-01',
            'letter_code' => 'A',
            'prod_qty' => 100,
            'job_number' => 'JOB-100',
            'material_fields' => [
                'material_lot' => 'MAT-1',
                'rubber_lot' => 'RUB-1',
            ],
            'status' => 'approved',
        ], $overrides));
    }
}
