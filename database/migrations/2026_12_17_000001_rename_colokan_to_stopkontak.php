<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Istilah "colokan" di layar diganti "stopkontak". Hanya data yang tampil yang berubah: nama fasilitas dan kalimat
 * buatan seeder demo. Kode fasilitas tetap "colokan", dan tulisan lain dari pengunjung tidak disentuh.
 */
return new class extends Migration
{
    private const DEMO_SENTENCES = [
        'Colokan tersedia di banyak meja.' => 'Stopkontak tersedia di banyak meja.',
        'Colokan ada di hampir setiap meja' => 'Stopkontak ada di hampir setiap meja',
    ];

    public function up(): void
    {
        DB::table('facilities')->where('code', 'colokan')->update(['name' => 'Stopkontak']);
        $this->replaceSentences(self::DEMO_SENTENCES);
    }

    public function down(): void
    {
        DB::table('facilities')->where('code', 'colokan')->update(['name' => 'Colokan / stopkontak']);
        $this->replaceSentences(array_flip(self::DEMO_SENTENCES));
    }

    /**
     * @param  array<string, string>  $sentences  kalimat lama => kalimat baru
     */
    private function replaceSentences(array $sentences): void
    {
        foreach (['reviews', 'posts'] as $table) {
            foreach ($sentences as $old => $new) {
                DB::update("UPDATE {$table} SET body = replace(body, ?, ?) WHERE strpos(body, ?) > 0", [$old, $new, $old]);
            }
        }
    }
};
