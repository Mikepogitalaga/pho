<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Program;
use App\Models\Receiving;
use App\Models\ReceivingItem;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ReceivingMultiImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_preview_groups_multiple_receivings_correctly()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $supplier = Supplier::create(['company_name' => 'ABC PHARMA CORP', 'supplier_type' => 'GSO']);
        $program1 = Program::create(['name' => 'Maternal & Child Health', 'description' => 'MCH']);
        $program2 = Program::create(['name' => 'Dental Health', 'description' => 'DH']);

        // CSV with 2 distinct receivings:
        // Group 1: PO-101, RIS-001, Maternal & Child Health (2 items)
        // Group 2: PO-202, PTR-002, Dental Health (1 item)
        $csvContent = implode("\n", [
            'Purchase Order / Source Document No.,SUPPLIER/DEALER,ICS /PTR /RIS,Date(PTR/RIS/ICS,Product Code,Item Description,Lot_number,expiry_date,Quantity_received,UOM,unit_cost,Date Received,Location,Stock Keeping Unit(Program),Program Coordinator',
            'PO-101,ABC PHARMA CORP,RIS-001,2026-10-01,,Amoxicillin 500mg,LOT-01,2028-10-01,100,capsule,5.50,2026-10-05,Shelf A,Maternal & Child Health,Dr. Smith',
            'PO-101,ABC PHARMA CORP,RIS-001,2026-10-01,,Paracetamol 500mg,LOT-02,2028-11-01,200,tablet,2.00,2026-10-05,Shelf A,Maternal & Child Health,Dr. Smith',
            'PO-202,ABC PHARMA CORP,PTR-002,2026-10-02,,Dental Floss Pack,LOT-03,2029-01-01,50,pack,25.00,2026-10-06,Shelf B,Dental Health,Dr. Jones',
        ]);

        $file = UploadedFile::fake()->createWithContent('multi_receivings.csv', $csvContent);

        $response = $this->actingAs($user)->postJson(route('receivings.import-preview'), [
            'import_file' => $file,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success'        => true,
            'is_multi_group' => true,
            'total_groups'   => 2,
            'total_items'    => 3,
        ]);

        $data = $response->json();
        $this->assertCount(2, $data['groups']);
        $this->assertEquals('PO-101', $data['groups'][0]['po_number']);
        $this->assertEquals('RIS-001', $data['groups'][0]['ics_ptr_ris']);
        $this->assertEquals('Maternal & Child Health', $data['groups'][0]['stock_keeping_unit']);
        $this->assertCount(2, $data['groups'][0]['items']);

        $this->assertEquals('PO-202', $data['groups'][1]['po_number']);
        $this->assertEquals('PTR-002', $data['groups'][1]['ics_ptr_ris']);
        $this->assertEquals('Dental Health', $data['groups'][1]['stock_keeping_unit']);
        $this->assertCount(1, $data['groups'][1]['items']);
    }

    public function test_import_store_saves_multiple_receivings_at_once()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $supplier = Supplier::create(['company_name' => 'MEDITECH SUPPLIES', 'supplier_type' => 'GSO']);
        $program1 = Program::create(['name' => 'EPI Vaccines', 'description' => 'EPI']);
        $program2 = Program::create(['name' => 'Tuberculosis Control', 'description' => 'TB']);

        $payload = [
            'groups' => [
                [
                    'po_number'           => 'PO-BULK-001',
                    'ics_ptr_ris'         => 'RIS-EPI-01',
                    'stock_keeping_unit'  => 'EPI Vaccines',
                    'supplier_id'         => $supplier->id,
                    'supplier_dealer'     => $supplier->company_name,
                    'date_received'       => '2026-10-20',
                    'document_date'       => '2026-10-18',
                    'program_coordinator' => 'Nurse Joy',
                    'location'            => 'Cold Room 1',
                    'items'               => [
                        [
                            'item_description'  => 'BCG Vaccine 1ml',
                            'item_code'         => '',
                            'quantity_received' => 50,
                            'uom'               => 'vial',
                            'lot_number'        => 'BCG-991',
                            'expiry_date'       => '2027-12-31',
                            'unit_cost'         => 120.00,
                            'location'          => 'Cold Room 1',
                        ],
                        [
                            'item_description'  => 'Hepatitis B Vaccine',
                            'item_code'         => '',
                            'quantity_received' => 40,
                            'uom'               => 'vial',
                            'lot_number'        => 'HEP-882',
                            'expiry_date'       => '2027-10-31',
                            'unit_cost'         => 95.00,
                            'location'          => 'Cold Room 1',
                        ]
                    ]
                ],
                [
                    'po_number'           => 'PO-BULK-002',
                    'ics_ptr_ris'         => 'PTR-TB-02',
                    'stock_keeping_unit'  => 'Tuberculosis Control',
                    'supplier_id'         => $supplier->id,
                    'supplier_dealer'     => $supplier->company_name,
                    'date_received'       => '2026-10-21',
                    'document_date'       => '2026-10-19',
                    'program_coordinator' => 'Dr. House',
                    'location'            => 'Pharmacy Shelf 3',
                    'items'               => [
                        [
                            'item_description'  => 'Rifampicin 300mg',
                            'item_code'         => '',
                            'quantity_received' => 100,
                            'uom'               => 'capsule',
                            'lot_number'        => 'RIF-110',
                            'expiry_date'       => '2028-06-30',
                            'unit_cost'         => 8.50,
                            'location'          => 'Pharmacy Shelf 3',
                        ]
                    ]
                ]
            ]
        ];

        $response = $this->actingAs($user)->postJson(route('receivings.import-store'), $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success'          => true,
            'receivings_count' => 2,
            'items_count'      => 3,
        ]);

        // Assert 2 receivings were created
        $this->assertDatabaseHas('receivings', [
            'po_number'          => 'PO-BULK-001',
            'ics_ptr_ris'        => 'RIS-EPI-01',
            'stock_keeping_unit' => 'EPI Vaccines',
        ]);
        $this->assertDatabaseHas('receivings', [
            'po_number'          => 'PO-BULK-002',
            'ics_ptr_ris'        => 'PTR-TB-02',
            'stock_keeping_unit' => 'Tuberculosis Control',
        ]);

        // Assert 3 receiving items were created with generated codes matching program prefixes
        $this->assertDatabaseHas('receiving_items', [
            'item_description'  => 'BCG Vaccine 1ml',
            'quantity_received' => 50,
            'lot_number'        => 'BCG-991',
        ]);
        $this->assertDatabaseHas('receiving_items', [
            'item_description'  => 'Rifampicin 300mg',
            'quantity_received' => 100,
            'lot_number'        => 'RIF-110',
        ]);

        // Assert inventory quantity on hand was updated
        $bcgItem = Item::where('name', 'BCG Vaccine 1ml')->first();
        $this->assertNotNull($bcgItem);
        $this->assertEquals(50, $bcgItem->quantity_on_hand);

        $rifItem = Item::where('name', 'Rifampicin 300mg')->first();
        $this->assertNotNull($rifItem);
        $this->assertEquals(100, $rifItem->quantity_on_hand);
    }

    public function test_forward_fill_grouping_and_supplier_autocreation()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Program::create(['name' => 'Rabies Program', 'description' => 'RAB']);

        // Row 1 has PO and Program
        // Row 2 leaves PO, ICS, Program blank -> should inherit from Row 1
        // Row 3 has a different PO -> should start new group
        $csvContent = implode("\n", [
            'Purchase Order / Source Document No.,SUPPLIER/DEALER,ICS /PTR /RIS,Date(PTR/RIS/ICS,Product Code,Item Description,Lot_number,expiry_date,Quantity_received,UOM,unit_cost,Date Received,Location,Stock Keeping Unit(Program),Program Coordinator',
            'PO-RAB-01,NEW UNKNOWN SUPPLIER CORP,ICS-001,2026-10-01,,Anti-Rabies Vaccine 0.5ml,LOT-R1,2028-10-01,15,vial,550.00,2026-10-05,Cold Room,Rabies Program,Dr. Watson',
            ',,,,,Cotton Roll,LOT-R2,2029-01-01,20,roll,30.00,,,,',
            'PO-RAB-02,NEW UNKNOWN SUPPLIER CORP,ICS-002,2026-10-02,,Syringe 1ml Auto-Disable,LOT-R3,2029-05-01,100,piece,8.50,2026-10-06,Cold Room,Rabies Program,Dr. Watson',
        ]);

        $file = UploadedFile::fake()->createWithContent('forward_fill.csv', $csvContent);

        $previewResponse = $this->actingAs($user)->postJson(route('receivings.import-preview'), [
            'import_file' => $file,
        ]);

        $previewResponse->assertStatus(200);
        $previewData = $previewResponse->json();

        // Expect 2 groups:
        // Group 1: PO-RAB-01 with 2 items (Anti-Rabies and Cotton Roll)
        // Group 2: PO-RAB-02 with 1 item (Syringe)
        $this->assertCount(2, $previewData['groups']);
        $this->assertEquals('PO-RAB-01', $previewData['groups'][0]['po_number']);
        $this->assertCount(2, $previewData['groups'][0]['items']);
        $this->assertEquals('Anti-Rabies Vaccine 0.5ml', $previewData['groups'][0]['items'][0]['item_description']);
        $this->assertEquals('Cotton Roll', $previewData['groups'][0]['items'][1]['item_description']);

        $this->assertEquals('PO-RAB-02', $previewData['groups'][1]['po_number']);
        $this->assertCount(1, $previewData['groups'][1]['items']);

        // Now save via importStore
        $storeResponse = $this->actingAs($user)->postJson(route('receivings.import-store'), [
            'groups' => $previewData['groups'],
        ]);

        $storeResponse->assertStatus(200);

        // Verify supplier was auto-created because it didn't exist in DB
        $this->assertDatabaseHas('suppliers', [
            'company_name' => 'NEW UNKNOWN SUPPLIER CORP',
        ]);

        // Verify 2 receivings created
        $this->assertDatabaseHas('receivings', [
            'po_number'   => 'PO-RAB-01',
            'ics_ptr_ris' => 'ICS-001',
        ]);
        $this->assertDatabaseHas('receivings', [
            'po_number'   => 'PO-RAB-02',
            'ics_ptr_ris' => 'ICS-002',
        ]);

        // Verify generated item code starts with RAB prefix
        $antiRabiesItem = ReceivingItem::where('item_description', 'Anti-Rabies Vaccine 0.5ml')->first();
        $this->assertNotNull($antiRabiesItem);
        $this->assertStringStartsWith('RAB-', $antiRabiesItem->item_code);
    }

    public function test_na_expiry_date_is_imported_as_blank_and_saved_as_null()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Supplier::create(['company_name' => 'NO EXPIRY SUPPLIER', 'supplier_type' => 'GSO']);

        $csvContent = implode("\n", [
            'Purchase Order / Source Document No.,SUPPLIER/DEALER,ICS /PTR /RIS,Date(PTR/RIS/ICS,Product Code,Item Description,Lot_number,expiry_date,Quantity_received,UOM,unit_cost,Date Received,Location,Stock Keeping Unit(Program),Program Coordinator',
            'PO-NO-EXPIRY,NO EXPIRY SUPPLIER,ICS-NA-001,2026-10-01,,Non-Expiring Supply,LOT-NA,NA,10,box,5.00,2026-10-05,Shelf A,,',
        ]);

        $file = UploadedFile::fake()->createWithContent('no_expiry.csv', $csvContent);
        $previewResponse = $this->actingAs($user)->postJson(route('receivings.import-preview'), [
            'import_file' => $file,
        ]);

        $previewResponse->assertOk();
        $group = $previewResponse->json('groups.0');
        $this->assertSame('', $group['items'][0]['expiry_date']);

        $storeResponse = $this->actingAs($user)->postJson(route('receivings.import-store'), [
            'groups' => [$group],
        ]);

        $storeResponse->assertOk();
        $receivingItem = ReceivingItem::where('item_description', 'Non-Expiring Supply')->firstOrFail();
        $this->assertNull($receivingItem->expiry_date);
    }

    public function test_bulk_import_reuses_items_with_case_and_spacing_variations()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $supplier = Supplier::create(['company_name' => 'PARACETAMOL SUPPLIER', 'supplier_type' => 'GSO']);

        $payload = [
            'groups' => [[
                'po_number' => 'PO-PARA-001',
                'supplier_id' => $supplier->id,
                'date_received' => '2026-10-29',
                'items' => [
                    [
                        'item_description' => 'Paracetamol 50 MG',
                        'quantity_received' => 5,
                        'uom' => 'tablet',
                        'unit_cost' => 1.00,
                    ],
                    [
                        'item_description' => 'PARACETAMOL 50MG',
                        'quantity_received' => 7,
                        'uom' => 'tablet',
                        'unit_cost' => 1.00,
                    ],
                ],
            ]],
        ];

        $response = $this->actingAs($user)->postJson(route('receivings.import-store'), $payload);

        $response->assertOk();
        $receivingItems = ReceivingItem::whereIn('item_description', [
            'Paracetamol 50 MG',
            'PARACETAMOL 50MG',
        ])->get();

        $this->assertCount(2, $receivingItems);
        $this->assertCount(1, $receivingItems->pluck('item_id')->unique());
        $this->assertSame(12, $receivingItems->sum('quantity_received'));
        $this->assertSame('Paracetamol 50 MG', Item::findOrFail($receivingItems->first()->item_id)->name);
    }

    public function test_program_description_in_bulk_import_resolves_to_program_name()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Supplier::create(['company_name' => 'NCD SUPPLIER', 'supplier_type' => 'GSO']);
        Program::create(['name' => 'Non-Communicable Diseases', 'description' => 'NCD']);

        $csvContent = implode("\n", [
            'Purchase Order / Source Document No.,SUPPLIER/DEALER,ICS /PTR /RIS,Date(PTR/RIS/ICS,Product Code,Item Description,Lot_number,expiry_date,Quantity_received,UOM,unit_cost,Date Received,Location,Stock Keeping Unit(Program),Program Coordinator',
            'PO-NCD-001,NCD SUPPLIER,ICS-NCD-001,2026-10-01,,NCD Test Supply,LOT-NCD-001,2028-10-01,10,box,5.00,2026-10-05,Shelf A,NCD,',
        ]);

        $file = UploadedFile::fake()->createWithContent('ncd_program.csv', $csvContent);
        $previewResponse = $this->actingAs($user)->postJson(route('receivings.import-preview'), [
            'import_file' => $file,
        ]);

        $previewResponse->assertOk();
        $group = $previewResponse->json('groups.0');
        $this->assertSame('Non-Communicable Diseases', $group['stock_keeping_unit']);

        $storeResponse = $this->actingAs($user)->postJson(route('receivings.import-store'), [
            'groups' => [$group],
        ]);

        $storeResponse->assertOk();
        $this->assertDatabaseHas('receivings', [
            'po_number' => 'PO-NCD-001',
            'stock_keeping_unit' => 'Non-Communicable Diseases',
        ]);
        $this->assertStringStartsWith(
            'NCD-',
            ReceivingItem::where('item_description', 'NCD Test Supply')->firstOrFail()->item_code
        );
    }

    public function test_import_template_contains_all_18_fields()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($user)->get(route('receivings.import-template'));
        $response->assertStatus(200);

        $content = $response->streamedContent();
        $this->assertStringContainsString('Purchase Order / Source Document No.', $content);
        $this->assertStringContainsString('Supplier / Dealer', $content);
        $this->assertStringContainsString('ICS / PTR / RIS', $content);
        $this->assertStringContainsString('Date (PTR/RIS/ICS)', $content);
        $this->assertStringContainsString('Date Received', $content);
        $this->assertStringContainsString('Received By', $content);
        $this->assertStringContainsString('Stock Keeping Unit (Program)', $content);
        $this->assertStringContainsString('Program Coordinator', $content);
        $this->assertStringContainsString('Product Code', $content);
        $this->assertStringContainsString('Item Description', $content);
        $this->assertStringContainsString('Category', $content);
        $this->assertStringContainsString('UOM', $content);
        $this->assertStringContainsString('Lot / Batch / Model No.', $content);
        $this->assertStringContainsString('Expiry Date / Useful Life', $content);
        $this->assertStringContainsString('Quantity Received', $content);
        $this->assertStringContainsString('Unit Cost', $content);
        $this->assertStringContainsString('Location', $content);
        $this->assertStringContainsString('Reorder Level', $content);
    }

    public function test_import_store_persists_all_fields_and_edited_values()
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $supplier = Supplier::create(['company_name' => 'ALL FIELDS MEDICAL', 'supplier_type' => 'GSO']);
        Program::create(['name' => 'Dental Care', 'description' => 'DENT']);

        $payload = [
            'groups' => [
                [
                    'po_number'           => 'PO-ALL-001',
                    'ics_ptr_ris'         => 'ICS-ALL-001',
                    'stock_keeping_unit'  => 'Dental Care',
                    'supplier_id'         => $supplier->id,
                    'supplier_dealer'     => $supplier->company_name,
                    'date_received'       => '2026-10-29',
                    'document_date'       => '2026-10-25',
                    'received_by'         => 'Inspector Gadget',
                    'program_coordinator' => 'Dr. Smiles',
                    'location'            => 'Dental Cabinet A',
                    'items'               => [
                        [
                            'item_description'  => 'Composite Filling Resin 4g',
                            'item_code'         => 'DENT-CUSTOM-001',
                            'category'          => 'MDL',
                            'uom'               => 'syringe',
                            'lot_number'        => 'LOT-RESIN-22',
                            'expiry_date'       => '2028-11-30',
                            'quantity_received' => 25,
                            'unit_cost'         => 850.50,
                            'location'          => 'Dental Shelf 2',
                            'reorder_level'     => 10,
                        ]
                    ]
                ]
            ]
        ];

        $response = $this->actingAs($user)->postJson(route('receivings.import-store'), $payload);
        $response->assertStatus(200);

        // Check header stored (dates stored as datetime in DB)
        $this->assertDatabaseHas('receivings', [
            'po_number'           => 'PO-ALL-001',
            'ics_ptr_ris'         => 'ICS-ALL-001',
            'stock_keeping_unit'  => 'Dental Care',
            'received_by'         => 'Inspector Gadget',
            'program_coordinator' => 'Dr. Smiles',
        ]);
        $receiving = \App\Models\Receiving::where('po_number', 'PO-ALL-001')->first();
        $this->assertNotNull($receiving);
        $this->assertEquals('2026-10-25', $receiving->document_date->format('Y-m-d'));
        $this->assertEquals('2026-10-29', $receiving->date_received->format('Y-m-d'));

        // Check item stored (expiry_date stored as datetime in DB)
        $this->assertDatabaseHas('receiving_items', [
            'item_description'  => 'Composite Filling Resin 4g',
            'item_code'         => 'DENT-CUSTOM-001',
            'category'          => 'MDL',
            'uom'               => 'syringe',
            'lot_number'        => 'LOT-RESIN-22',
            'quantity_received' => 25,
            'unit_cost'         => 850.50,
            'location'          => 'Dental Shelf 2',
        ]);
        $ri = \App\Models\ReceivingItem::where('item_code', 'DENT-CUSTOM-001')->first();
        $this->assertNotNull($ri);
        $this->assertEquals('2028-11-30', $ri->expiry_date->format('Y-m-d'));

        // Check catalog item stored
        $this->assertDatabaseHas('items', [
            'name'          => 'Composite Filling Resin 4g',
            'category'      => 'MDL',
            'unit'          => 'syringe',
            'unit_cost'     => 850.50,
            'reorder_level' => 10,
            'location'      => 'Dental Shelf 2',
        ]);
    }
}
