<?php

namespace App\Models;

use App\Enums\PlanningDestination;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
    ];

    protected $hidden = [
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
        ];
    }

    public static function forTerminal(): ?self
    {
        $login = posix_getpwuid(posix_geteuid())['name'] ?? null;

        return $login && $login === config('todo.login') ? self::find(config('todo.user_id')) : null;
    }

    public function commonplaceEntries(): HasMany
    {
        return $this->hasMany(CommonplaceEntry::class);
    }

    public function ideas(): HasMany
    {
        return $this->hasMany(Idea::class);
    }

    public function tasks(): HasManyThrough
    {
        return $this->hasManyThrough(Task::class, TodoList::class);
    }

    public function inbox(): TodoList
    {
        return $this->planningList(PlanningDestination::Inbox);
    }

    public function planningList(PlanningDestination $destination): TodoList
    {
        $list = $destination->list();

        return $this->todoLists()->firstOrCreate(['system_key' => $list->value], ['name' => $list->label()]);
    }

    public function openProjects(): HasMany
    {
        return $this->todoLists()->projects()->whereNull('finished_at');
    }

    public function todoLists(): HasMany
    {
        return $this->hasMany(TodoList::class);
    }
}
