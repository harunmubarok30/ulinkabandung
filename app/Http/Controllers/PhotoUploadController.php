<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadPhotoRequest;
use App\Services\PhotoService;
use Illuminate\Http\JsonResponse;

/** FC-5 · menerima satu berkas dan mengembalikan upload token beserta URL pratinjau. */
class PhotoUploadController extends Controller
{
    public function store(UploadPhotoRequest $request, PhotoService $photos): JsonResponse
    {
        return response()->json($photos->stage($request->user(), $request->file('photo')), 201);
    }
}
