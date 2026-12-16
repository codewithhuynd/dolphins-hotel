<?php

namespace App\Http\Controllers\Host;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\User;
use App\Services\StaffInvitationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::in(UserRole::values())],
        ]);

        $users = User::withCount(['bookings' => fn ($query) => $query->withTrashed()])
            ->when($filters['q'] ?? null, function ($query, string $keyword) {
                $like = '%'.$keyword.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('full_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($filters['role'] ?? null, fn ($query, string $role) => $query->where('role', $role))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('host.users.index', compact('users'));
    }

    public function show(User $user)
    {
        $bookings = Booking::where('user_id', $user->id)
            ->with('room')
            ->latest()
            ->get();

        return view('host.users.show', compact('user', 'bookings'));
    }

    public function edit(User $user)
    {
        return view('host.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'full_name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'birthday' => 'nullable|date',
            'role' => ['sometimes', Rule::in(UserRole::values())],
        ]);

        if ($user->isHost() && $request->filled('role') && $request->role !== UserRole::Host->value) {
            return back()
                ->withInput()
                ->withErrors(['role' => 'Không thể hạ quyền tài khoản host.']);
        }

        $user->update([
            'full_name' => $request->full_name,
            'phone' => $request->phone,
            'birthday' => $request->birthday,
            'role' => $request->input('role', $user->role),
        ]);

        return redirect()->route('host.users.index')
            ->with('success', 'Đã cập nhật thông tin người dùng.');
    }

    public function destroy(User $user)
    {
        if (Auth::id() === $user->id) {
            return back()->withErrors('Bạn không thể xoá tài khoản của chính mình.');
        }

        if ($reason = $user->deletionBlockReason()) {
            return back()->withErrors($reason);
        }

        $user->delete();

        return back()->with('success', 'Đã xoá tài khoản '.$user->email.'.');
    }

    public function lock(User $user)
    {
        if (Auth::id() === $user->id) {
            return back()->withErrors('Bạn không thể khoá tài khoản của chính mình.');
        }

        if ($user->isHost()) {
            return back()->withErrors('Không thể khoá tài khoản chủ khách sạn.');
        }

        if (! $user->isLocked()) {
            $user->forceFill(['locked_at' => now()])->save();
        }

        return back()->with('success', 'Đã khoá tài khoản '.$user->email.'. Người này không thể đăng nhập nữa.');
    }

    public function unlock(User $user)
    {
        $user->forceFill(['locked_at' => null])->save();

        return back()->with('success', 'Đã mở khoá tài khoản '.$user->email.'.');
    }

    public function resendInvitation(User $user, StaffInvitationService $invitations)
    {
        if (! $user->isPendingInvitation()) {
            return back()->withErrors('Tài khoản này đã kích hoạt, không cần gửi lời mời.');
        }

        if ($user->isLocked()) {
            return back()->withErrors('Tài khoản đang bị khoá. Hãy mở khoá trước khi gửi lại lời mời.');
        }

        if ($invitations->recentlySent($user)) {
            return back()->withErrors('Vừa gửi lời mời cho người này. Vui lòng chờ 1 phút rồi thử lại.');
        }

        return $invitations->send($user)
            ? back()->with('success', 'Đã gửi lại lời mời tới '.$user->email.'. Link mới có hiệu lực 72 giờ, link cũ không dùng được nữa.')
            : back()->with('error', 'Chưa gửi được email mời. Vui lòng kiểm tra cấu hình mail rồi thử lại.');
    }
}
