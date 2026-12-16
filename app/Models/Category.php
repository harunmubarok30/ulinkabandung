<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name'])]
class Category extends Model
{
    public $timestamps = false;

    /**
     * Gambar sampul generik kategori (ilustrasi dari desain Stitch), bukan foto tempat tertentu.
     * Null bila berkasnya tidak ada, sehingga kartu kembali memakai warna kategori dan huruf awal nama.
     */
    public function coverUrl(): ?string
    {
        $file = "images/stitch/{$this->code}.jpg";

        return is_file(public_path($file)) ? asset($file) : null;
    }

    public function places(): HasMany
    {
        return $this->hasMany(Place::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }
}
