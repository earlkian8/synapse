<?php

use App\Http\Controllers\AssistantActionController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AssistantConversationController;
use App\Http\Controllers\Auth\VerifyEmailCodeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrganizationSwitchController;
use App\Http\Controllers\Public\CertificateVerificationController;
use App\Http\Controllers\Public\InvitationController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

// No front page of its own (ADR 0084): the landing site is the public front
// door. A guest goes to sign in; somebody signed in, to where sign-in lands.
Route::get('/', HomeController::class)->name('home');

// Where the invitation email's link lands. Public on purpose (ADR 0026): the
// recipient may not have an account anywhere yet. Shows who is inviting them and
// the code to type — it never redeems anything, which happens in the app.
Route::get('invite/{token}', [InvitationController::class, 'show'])
    ->middleware('throttle:20,1')
    ->name('invite.show');

// Checking a printed certificate (ADR 0111). Public on purpose: the employer or
// client holding the paper has no account here. The QR code opens the code's own
// address; the address printed beside it opens a box to type the code into.
// Throttled like the other public lookups — a code is safe while guessing is slow.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('verify', [CertificateVerificationController::class, 'index'])->name('certificates.verify.index');
    Route::post('verify', [CertificateVerificationController::class, 'lookup'])->name('certificates.verify.lookup');
    Route::get('verify/{code}', [CertificateVerificationController::class, 'show'])
        ->where('code', '[A-Za-z0-9-]{1,24}')
        ->name('certificates.verify');
});

// Uploaded files (ADR 0087). The bucket is private and serves nothing: a file is
// streamed only to somebody signed in to the workspace it belongs to who may see
// its record. Company logos are the exception — the careers and invitation pages
// show them signed out — and their route reaches that one folder only.
Route::get('logos/{file}', [FileController::class, 'logo'])
    ->where('file', '[A-Za-z0-9._-]+')
    ->name('files.logo');
Route::middleware('auth')->get('files/{path}', [FileController::class, 'show'])
    ->where('path', '.+')
    ->name('files.show');

// Switch the active organisation (employees / admins of more than one company).
// Only `auth` — switching must work regardless of the new org's verification state.
Route::middleware('auth')->post('organization/switch', [OrganizationSwitchController::class, 'update'])
    ->name('organization.switch');

// Confirming an email address from the code it was sent. Fortify owns the screen
// (`verification.notice`) and the resend (`verification.send`); this is the third
// leg, which its link-based flow had no need of. Only `auth` — the caller is by
// definition not verified yet. Throttled because a six-digit code is only safe
// while guessing it is slow.
Route::middleware(['auth', 'throttle:6,1'])
    ->post('email/verify', [VerifyEmailCodeController::class, 'store'])
    ->name('verification.code');

Route::middleware(['auth', 'verified'])->group(function () {
    // The post-login landing: pick which company to work in (skipped for users
    // with a single membership). See WorkspaceController.
    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces');
    // Starting another company of one's own (ADR 0089) — an HR officer who works
    // for two employers keeps one sign-in. Throttled: each one is a whole tenant.
    Route::post('workspaces', [WorkspaceController::class, 'store'])->middleware('throttle:10,60')->name('workspaces.store');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Global search — the ⌘K palette (ADR 0069). Open to everybody signed in:
    // each kind of result is gated by its own screen's permission inside.
    Route::get('search', SearchController::class)->middleware('throttle:search')->name('search');

    // The floating agentic assistant. Open to any authenticated user; the agent
    // exposes only the HR modules the user is permitted to use. Conversations are
    // persisted per user so history survives across sessions and devices.
    // Throttled: a turn spends Gemini quota and fans out into tool calls, so
    // being signed in is not a licence to run it in a loop. See AppServiceProvider.
    Route::post('assistant', [AssistantController::class, 'send'])->middleware('throttle:assistant')->name('assistant');
    Route::get('assistant/conversations', [AssistantConversationController::class, 'index'])->name('assistant.conversations.index');
    Route::delete('assistant/conversations', [AssistantConversationController::class, 'clear'])->name('assistant.conversations.clear');
    Route::post('assistant/conversations/{conversation}/regenerate', [AssistantController::class, 'regenerate'])->middleware('throttle:assistant')->name('assistant.regenerate');
    Route::get('assistant/conversations/{conversation}', [AssistantConversationController::class, 'show'])->name('assistant.conversations.show');
    Route::patch('assistant/conversations/{conversation}', [AssistantConversationController::class, 'update'])->name('assistant.conversations.update');
    Route::delete('assistant/conversations/{conversation}', [AssistantConversationController::class, 'destroy'])->name('assistant.conversations.destroy');
    // Answering an action the assistant held for confirmation (ADR 0049). No
    // model call is made, so these sit outside the Gemini quota limiter — but
    // they are still limited, because a token is a capability worth guessing at.
    Route::post('assistant/actions/confirm', [AssistantActionController::class, 'confirm'])->middleware('throttle:assistant-actions')->name('assistant.actions.confirm');
    Route::post('assistant/actions/cancel', [AssistantActionController::class, 'cancel'])->middleware('throttle:assistant-actions')->name('assistant.actions.cancel');
});

require __DIR__.'/settings.php';
require __DIR__.'/system.php';
require __DIR__.'/careers.php';
require __DIR__.'/employees.php';
require __DIR__.'/recruitment.php';
require __DIR__.'/onboarding.php';
require __DIR__.'/leave.php';
require __DIR__.'/attendance.php';
require __DIR__.'/kiosk.php';
require __DIR__.'/performance.php';
require __DIR__.'/analytics.php';
require __DIR__.'/training.php';
require __DIR__.'/awards.php';
require __DIR__.'/events.php';
require __DIR__.'/check-ins.php';
require __DIR__.'/discipline.php';
require __DIR__.'/payroll.php';
require __DIR__.'/offboarding.php';
require __DIR__.'/reports.php';
require __DIR__.'/setup.php';
require __DIR__.'/help.php';
require __DIR__.'/legal.php';
