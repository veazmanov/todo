<?php

use App\Console\Terminal\CommonplaceBook;
use App\Console\Terminal\CommonplaceReader;
use App\Models\User;
use Illuminate\Validation\ValidationException;

test('cpb only captures for the configured login and keeps thoughts out of planning and ideas', function () {
    $user = User::factory()->create();
    config(['todo.login' => 'unmapped', 'todo.user_id' => $user->id]);
    $this->artisan('cpb', ['mode' => 'add', 'text' => 'Private'])->assertFailed();
    config(['todo.login' => posix_getpwuid(posix_geteuid())['name']]);
    $this->artisan('cpb', ['mode' => 'add', 'text' => 'Look twice'])->assertSuccessful();
    expect($user->commonplaceEntries()->sole()->body)->toBe('Look twice')
        ->and($user->ideas()->count())->toBe(0)
        ->and($user->tasks()->count())->toBe(0)
        ->and($user->todoLists()->count())->toBe(0);
});

test('commonplace search includes attribution, commentary and tags and rejects stale or foreign edits', function () {
    $book = new CommonplaceBook(User::factory()->create());
    $other = new CommonplaceBook(User::factory()->create());
    $entry = $book->save(['kind' => 'quotation', 'body' => 'A passage', 'author' => 'Zoë', 'source' => 'Book 2, p. 31']);
    $book->save(['commentary' => 'Think again', 'tags' => ['essays']], $entry);
    $shown = $book->entries()->sole();
    foreach (['passage', 'ZOË', 'p. 31', 'again', 'essay'] as $term) {
        expect($book->entries($term)->sole()->id)->toBe($entry->id);
    }
    expect($other->entries())->toBeEmpty();
    expect(fn () => $other->save(['body' => 'No'], $shown))->toThrow(ValidationException::class);
    expect(fn () => $book->save(['body' => 'Stale'], $entry))->toThrow(ValidationException::class);
    expect(fn () => $book->save(['kind' => 'thought', 'body' => ' ']))->toThrow(ValidationException::class);
    expect($shown->refresh()->body)->toBe('A passage');
});

test('commonplace today uses Amsterdam midnight and strips terminal control sequences', function () {
    $book = new CommonplaceBook(User::factory()->create());
    $this->travelTo(now('UTC')->setDate(2026, 6, 10)->setTime(21, 59));
    $book->save(['kind' => 'thought', 'body' => 'Yesterday']);
    $this->travel(2)->minutes();
    $entry = $book->save(['kind' => 'excerpt', 'body' => "Today\033[2J\nNext line"]);
    expect($book->entries(today: true)->sole()->id)->toBe($entry->id)
        ->and(CommonplaceReader::passage($entry))->toContain('11 Jun 2026', 'Next line')->not->toContain("\033");
});
