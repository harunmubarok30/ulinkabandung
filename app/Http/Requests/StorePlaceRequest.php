<?php

namespace App\Http\Requests;

/** FC-12A · tempat baru oleh Admin; aturan sama dengan editor FC-8 (harga dan menu opsional, diisi nanti lewat editor). */
class StorePlaceRequest extends UpdatePlaceInfoRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }
}
