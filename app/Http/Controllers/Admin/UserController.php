<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** #4 bulk import, #6 roles, #7 activate/deactivate/archive, #15 parent linking, #100 soft delete. */
class UserController extends Controller
{
    public function index(Request $request)
    {
        $users = User::query()
            ->when($request->query('trashed'), fn ($q) => $q->onlyTrashed())
            ->when($request->query('role'), fn ($q, $r) => $q->where('role', $r))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('email', 'like', '%'.addcslashes($s, '%_\\').'%')->orWhere('student_number', 'like', '%'.addcslashes($s, '%_\\').'%')))
            ->orderBy('name')->paginate(30)->withQueryString();

        return view('admin.users.index', ['users' => $users, 'roles' => $this->assignableRoles($request->user())]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'role' => ['required', Rule::in(array_keys($this->assignableRoles($request->user())))],
            'student_number' => ['nullable', 'string', 'max:40'],
        ]);
        $user = $this->createAndInvite($data);
        AuditLog::record('user.created', $user, ['role' => $user->role]);

        return back()->with('status', $user->name.' added. A set-password link was emailed.');
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:5120']]);
        $roles = array_keys($this->assignableRoles($request->user()));
        $created = 0;
        $errors = [];
        foreach (Csv::read($request->file('file')->getRealPath()) as $i => $row) {
            $line = $i + 2;
            $email = strtolower(trim($row['email'] ?? ''));
            $role = strtolower(trim($row['role'] ?? 'student')) ?: 'student';
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || trim($row['name'] ?? '') === '') {
                $errors[] = "Line {$line}: name and a valid email are required.";
            } elseif (! in_array($role, $roles, true)) {
                $errors[] = "Line {$line}: role “{$role}” is not allowed.";
            } elseif (User::withTrashed()->where('email', $email)->exists()) {
                $errors[] = "Line {$line}: {$email} already has an account.";
            } else {
                $this->createAndInvite(['name' => trim($row['name']), 'email' => $email, 'role' => $role, 'student_number' => trim($row['student_number'] ?? '') ?: null, 'is_minor' => in_array(strtolower(trim($row['is_minor'] ?? '')), ['1', 'yes', 'true', 'y'], true)]);
                $created++;
            }
            if ($i >= 4999) {
                $errors[] = 'Stopped after 5,000 rows.';
                break;
            }
        }
        AuditLog::record('user.import', null, ['created' => $created, 'errors' => count($errors)]);

        return back()->with('status', "Imported {$created} account(s).")->with('import_errors', array_slice($errors, 0, 50));
    }

    public function edit(Request $request, User $user)
    {
        return view('admin.users.edit', [
            'user' => $user->load('children', 'guardians'),
            'roles' => $this->assignableRoles($request->user()),
            'courses' => $user->isInstructor() ? $user->teachingCourses()->get() : $user->enrolledCourses()->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->guardTarget($request, $user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys($this->assignableRoles($request->user())))],
            'student_number' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:40'],
            'last_name' => ['nullable', 'string', 'max:80'],
            'first_name' => ['nullable', 'string', 'max:120'],
            'middle_initial' => ['nullable', 'string', 'max:10'],
            'sex' => ['nullable', Rule::in(['male', 'female'])],
            'year_section' => ['nullable', 'string', 'max:40'],
        ]);
        $oldRole = $user->role;
        $data['is_minor'] = $request->boolean('is_minor');
        if ($data['is_minor'] !== (bool) $user->is_minor) {
            AuditLog::record('user.minor_changed', $user, ['is_minor' => $data['is_minor']]);
        }
        $user->update($data);
        if ($oldRole !== $user->role) {
            AuditLog::record('user.role_changed', $user, ['from' => $oldRole, 'to' => $user->role]);
        }
        if ($request->boolean('reset_2fa')) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
            AuditLog::record('user.2fa_reset', $user);
        }
        if ($request->boolean('send_reset')) {
            Password::sendResetLink(['email' => $user->email]);
        }

        return back()->with('status', 'User saved.');
    }

    public function status(Request $request, User $user)
    {
        $this->guardTarget($request, $user);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive', 'archived'])]]);
        abort_if($user->id === $request->user()->id, 422, 'You cannot change your own status.');
        $user->update($data);
        AuditLog::record('user.status', $user, $data);

        return back()->with('status', $user->name.' is now '.$data['status'].'.');
    }

    public function linkChild(Request $request, User $user)
    {
        abort_unless($user->isParent(), 422);
        $data = $request->validate(['email' => ['required', 'email'], 'unlink' => ['nullable', 'integer']]);
        if ($request->filled('unlink')) {
            $user->children()->detach($request->input('unlink'));

            return back()->with('status', 'Student unlinked.');
        }
        $student = User::where('email', $data['email'])->where('role', 'student')->first();
        if (! $student) {
            return back()->withErrors(['email' => 'No student account has that email.']);
        }
        $user->children()->syncWithoutDetaching([$student->id]);
        AuditLog::record('user.guardian_linked', $user, ['student_id' => $student->id]);

        return back()->with('status', $student->name.' linked.');
    }

    public function destroy(Request $request, User $user)
    {
        $this->guardTarget($request, $user);
        abort_if($user->id === $request->user()->id, 422);
        $user->delete();
        AuditLog::record('user.deleted', $user);

        return redirect()->route('admin.users.index')->with('status', 'User moved to the trash.');
    }

    public function restore(Request $request, User $user)
    {
        $user->restore();
        AuditLog::record('user.restored', $user);

        return back()->with('status', 'User restored.');
    }

    private function createAndInvite(array $data): User
    {
        $user = User::create($data + ['password' => Str::password(32), 'status' => 'active']);
        $user->forceFill(['email_verified_at' => now()])->save(); // the registrar vouches for school emails
        Password::sendResetLink(['email' => $user->email]);

        return $user;
    }

    /** Admins cannot create or promote Super Admins. */
    private function assignableRoles(User $actor): array
    {
        return $actor->isSuperAdmin() ? User::ROLES : array_diff_key(User::ROLES, ['super_admin' => true]);
    }

    private function guardTarget(Request $request, User $user): void
    {
        abort_if($user->isSuperAdmin() && ! $request->user()->isSuperAdmin(), 403);
    }
}
