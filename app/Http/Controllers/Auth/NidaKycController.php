<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\NidaMockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class NidaKycController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        $user = User::query()->find((int) $request->session()->get('pending_nida_user_id', 0));

        if ($user === null) {
            $request->session()->forget('pending_nida_user_id');

            return redirect()->route('register');
        }

        if ($user->nida_verified_at !== null) {
            return redirect()->route('login');
        }

        return view('auth.nida', [
            'user' => $user,
            'mockEnabled' => app()->environment(['local', 'testing']) && config('services.nida.driver') === 'mock',
        ]);
    }

    public function store(Request $request, NidaMockService $nidaMockService): RedirectResponse
    {
        $validated = $request->validate([
            'nida_number' => ['required', 'string', 'max:64'],
        ]);

        $user = User::query()->find((int) $request->session()->get('pending_nida_user_id', 0));

        if ($user === null) {
            $request->session()->forget('pending_nida_user_id');

            return redirect()->route('register');
        }

        $profile = $nidaMockService->findProfile($validated['nida_number']);

        if ($profile === null) {
            return back()
                ->withErrors(['nida_number' => 'That demo NIDA record was not found.'])
                ->withInput($request->only('nida_number'));
        }

        if (Str::lower(trim($user->name)) !== Str::lower(trim($profile['name']))) {
            return back()
                ->withErrors(['nida_number' => 'The demo NIDA name does not match the name on this account.'])
                ->withInput($request->only('nida_number'));
        }

        $user->forceFill(['nida_verified_at' => now()])->save();
        $request->session()->forget('pending_nida_user_id');

        return redirect()->route('login')->with('status', 'Your demo identity check is complete. You can now sign in.');
    }
}
