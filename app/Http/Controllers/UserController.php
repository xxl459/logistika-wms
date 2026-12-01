<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['search' => ['nullable', 'string', 'max:255']]);
        $search = trim((string) $request->input('search', ''));
        $users = User::query()->when($search !== '', function ($query) use ($search): void {
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%');
            });
        })->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return view('users.index', compact('users', 'search'));
    }

    public function create(): View
    {
        return view('users.create', ['user' => new User(['role' => User::ROLE_EMPLOYEE, 'active' => true])]);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $user = User::create($request->safe()->only(['name', 'email', 'role', 'active', 'password']));

        return redirect()->route('admin.users.show', $user)->with('status', 'User created successfully.');
    }

    public function show(User $user): View
    {
        return view('users.show', compact('user'));
    }

    public function edit(User $user): View
    {
        return view('users.edit', compact('user'));
    }

    public function update(SaveUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->safe()->only(['name', 'email', 'role', 'active', 'password']);
        DB::transaction(function () use ($request, $user, $data): void {
            // Serialize administrator changes to preserve the last active administrator.
            $administrators = User::where('role', User::ROLE_ADMIN)->where('active', true)->orderBy('id')->lockForUpdate()->get();
            abort_unless($administrators->contains('id', $request->user()->id), 403);
            $target = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($target->is($request->user()) && ! $data['active']) {
                throw ValidationException::withMessages(['active' => 'You cannot deactivate your own account.']);
            }
            if ($target->isAdministrator() && (! $data['active'] || $data['role'] !== User::ROLE_ADMIN) && $administrators->count() <= 1) {
                throw ValidationException::withMessages(['role' => 'At least one active administrator must remain.']);
            }
            if (empty($data['password'])) {
                unset($data['password']);
            } else {
                $data['remember_token'] = Str::random(60);
            }
            $target->forceFill($data)->save();
            if (isset($data['password']) || ! $target->active) {
                DB::table('sessions')->where('user_id', $target->id)->delete();
            }
        }, 3);

        return redirect()->route('admin.users.show', $user)->with('status', 'User updated successfully.');
    }
}
