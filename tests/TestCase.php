<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pengaman: RefreshDatabase menjalankan migrate:fresh, yang menghapus semua tabel.
        // Jangan pernah izinkan itu terjadi pada basis data kerja `ulinkabandung` (berisi 2.100 tempat).
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, 'test')) {
            throw new RuntimeException("Tes menolak berjalan pada basis data '{$database}': nama harus berakhiran 'test'.");
        }
    }
}
