<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RegistrationGate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    public function create(RegistrationGate $registration)
    {
        abort_unless($registration->isOpen(), 404);
        return view('auth.register');
    }
    public function store(Request $request, RegistrationGate $registration)
    {
        abort_unless($registration->isOpen(), 404); // direct POSTs get the same answer as the hidden form
        $request->merge(['email' => RegistrationGate::normalizeEmail($request->input('email'))]);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        if (!$registration->allows($data['email'])) {
            throw ValidationException::withMessages(['email' => RegistrationGate::NOT_ALLOWED]);
        }
        try {
            // Rules are checked again and the role is chosen under the registration lock.
            $user = $registration->register($data['email'], fn (string $role) => User::create($data + ['role' => $role]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => 'email'])]);
        }
        Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('dashboard')->with('success', 'Welcome to He & She Coffee VendorSync.');
    }
}
