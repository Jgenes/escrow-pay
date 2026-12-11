<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ControlNumberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ControlNumberController extends Controller
{
    public function __construct(private ControlNumberService $controlNumberService) {}

    public function show(Request $request): View
    {
        return view('auth.control-numbers', [
            'user' => $this->authenticatedUser($request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->controlNumberService->generateFor($this->authenticatedUser($request));

        return redirect()->route('control-numbers.show')
            ->with('control_number_notice', 'Your permanent Airlipa payment number is ready.');
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
