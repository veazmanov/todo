<?php

use App\Http\Controllers\OrganisationController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TodoListController;
use App\Http\Controllers\WeeklyReviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect(auth()->check() ? route('planning', 'today') : route('login'));
});

Route::middleware(['auth', 'profile.complete'])->group(function () {
    Route::get('/someday', [TodoListController::class, 'legacySomeday']);
    Route::get('/{period}', [TodoListController::class, 'planning'])
        ->whereIn('period', ['today', 'this-week'])->name('planning');
    Route::patch('/tasks/{task}/defer', [TaskController::class, 'defer'])->name('tasks.defer');
    Route::patch('/tasks/{task}/plan', [TaskController::class, 'plan'])->name('tasks.plan');

    Route::get('/review', WeeklyReviewController::class)->name('review');
    Route::get('/search', [OrganisationController::class, 'search'])->name('search');
    Route::get('/blocked', [OrganisationController::class, 'blocked'])->name('blocked');
    Route::get('/done/{period}', [OrganisationController::class, 'done'])
        ->whereIn('period', ['today', 'this-week'])->name('done');
    Route::get('/scheduled', [OrganisationController::class, 'scheduled'])->name('scheduled');
    Route::patch('/order/lists', [OrganisationController::class, 'order'])->name('lists.order');
    Route::patch('/order/tasks/{list}', [OrganisationController::class, 'order'])->name('tasks.order');

    Route::get('/overview', [TodoListController::class, 'overview'])->name('lists.overview');
    Route::get('/lists', [TodoListController::class, 'index'])->name('lists.index');
    Route::post('/lists', [TodoListController::class, 'store'])->name('lists.store');
    Route::get('/lists/{list}', [TodoListController::class, 'show'])->name('lists.show');
    Route::patch('/lists/{list}', [TodoListController::class, 'update'])->name('lists.update');
    Route::patch('/lists/{list}/finish', [TodoListController::class, 'finish'])->name('lists.finish');
    Route::delete('/lists/{list}', [TodoListController::class, 'destroy'])->name('lists.destroy');

    Route::get('/tasks/similar', [TaskController::class, 'similar'])->name('tasks.similar');
    Route::get('/tasks/{project}', [TaskController::class, 'project'])->name('tasks.show');
    Route::post('/lists/{list}/projects/{project}/tasks', [TaskController::class, 'store'])->name('projects.store');
    Route::patch('/order/tasks/{list}/projects/{project}', [OrganisationController::class, 'order'])->name('projects.order');

    Route::post('/lists/{list}/tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::patch('/tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::post('/undo', [TaskController::class, 'undo'])->name('undo');
    Route::patch('/tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');
    Route::patch('/tasks/{task}/next-step', [TaskController::class, 'nextStep'])->name('tasks.next-step');
    Route::patch('/tasks/{task}/project', [TaskController::class, 'assignProject'])->name('tasks.project');
    Route::delete('/tasks/{task}', [TaskController::class, 'destroy'])->name('tasks.destroy');
});

require __DIR__.'/auth.php';
