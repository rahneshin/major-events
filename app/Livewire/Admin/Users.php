<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Enums\AccountType;
use App\Models\User;
use App\Services\Access\AdminUserService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/** مدیریت کاربران توسط ادمین سیستم: افزودن کاربر مجاز، تعلیق، اجازه‌ی میزبانی، مشاهده به‌جای کاربر */
#[Layout('layouts.admin')]
class Users extends Component
{
    use WithPagination;

    public string $search = '';

    public string $phone = '';

    public string $name = '';

    /** '' = کاربر در اولین ورود انتخاب کند */
    public string $accountType = '';

    public bool $canHost = true;

    public ?string $flash = null;

    public function mount(): void
    {
        $this->authorize('access-admin');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function addUser(AdminUserService $service): void
    {
        $this->authorize('access-admin');
        $this->flash = null;

        $this->validate([
            'phone' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:120'],
            'accountType' => ['nullable', 'in:,individual,organizational'],
        ], [], [
            'phone' => __('ui.phone'),
            'name' => __('access.name'),
        ]);

        $service->create(
            Auth::user(),
            $this->phone,
            $this->name !== '' ? $this->name : null,
            $this->accountType !== '' ? AccountType::from($this->accountType) : null,
            $this->canHost,
        );

        $this->reset(['phone', 'name', 'accountType']);
        $this->canHost = true;
        $this->flash = __('access.user_added');
    }

    public function toggleHost(int $userId, AdminUserService $service): void
    {
        $this->authorize('access-admin');

        $user = User::query()->findOrFail($userId);
        $service->setCanHost(Auth::user(), $user, ! $user->canHostEvents());
    }

    public function toggleStatus(int $userId, AdminUserService $service): void
    {
        $this->authorize('access-admin');

        $user = User::query()->findOrFail($userId);

        try {
            $service->setStatus(Auth::user(), $user, $user->isActive() ? 'suspended' : 'active');
        } catch (ValidationException|AuthorizationException $e) {
            $this->flash = $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : __('access.imp_not_allowed');
        }
    }

    public function render()
    {
        $term = trim($this->search);

        $users = User::query()
            ->when($term !== '', function ($query) use ($term) {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%';
                $query->where(fn ($q) => $q->where('phone', 'like', $like)->orWhere('name', 'like', $like));
            })
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.users', ['users' => $users])
            ->title(__('access.users_title'));
    }
}
