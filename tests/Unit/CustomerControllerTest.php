<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CustomerControllerTest extends TestCase
{
    use DatabaseTransactions;

    public function testStore(): void
    {
        $data = [
            'nama' => 'Test',
            'singkatan' => 'T',
            'cp' => 'Test CP',
            'no_wa' => '1234567890',
            'alamat' => 'Test Address',
            'harga' => '1000',
            'npwp' => '000000000000000',
            'ppn_kumulatif' => 1,
        ];

        $this->actingAs(new User(['role' => 'admin']))
            ->post(route('db.customer.store'), $data)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('customers', $data);
    }
}
