<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampusResource;
use App\Models\Campus;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampusController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return CampusResource::collection(Campus::query()->orderBy('id')->get());
    }
}
