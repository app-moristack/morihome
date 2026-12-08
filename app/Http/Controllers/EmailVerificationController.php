<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EmailVerificationController extends Controller
{
    public function verify(User $id, string $hash): RedirectResponse
    {
        abort_unless($id->needsEmailVerification() || $id->hasVerifiedEmail(), 403);
        abort_unless(hash_equals(sha1($id->getEmailForVerification()), $hash), 403);

        if (! $id->hasVerifiedEmail() && $id->markEmailAsVerified()) {
            event(new Verified($id));
        }

        return redirect('/dashboard');
    }

    public function resend(Request $request): Response
    {
        if ($request->user()->needsEmailVerification()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->noContent();
    }
}
