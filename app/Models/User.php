<?php

namespace App\Models;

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

    public function tasks(): HasManyThrough
    {
        return $this->hasManyThrough(Task::class, TodoList::class);
    }

    public function inbox(): TodoList
    {
        return $this->planningList('inbox');
    }

    public function planningList(string $key): TodoList
    {
        return $this->todoLists()->firstOrCreate(['system_key' => $key], ['name' => TodoList::PLANNING[$key]]);
    }

    public function todoLists(): HasMany
    {
        return $this->hasMany(TodoList::class);
    }
}
