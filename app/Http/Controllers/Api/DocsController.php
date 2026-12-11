<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Illuminate\View\View;

class DocsController extends Controller
{
    public function index(): View
    {
        return view('api.docs');
    }

    public function openapi(): Response
    {
        return response(
            file_get_contents(base_path('public/openapi.yaml')),
            200,
            ['Content-Type' => 'application/yaml'],
        );
    }
}
