<?php

use App\Models\Category;
use App\Models\Ceremony;
use App\Models\Nominee;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('makes the first registered user an admin and the rest regular users', function () {
    $first = $this->postJson('/api/register', ['email' => 'a@example.com', 'password' => 'secret1']);
    $second = $this->postJson('/api/register', ['email' => 'b@example.com', 'password' => 'secret1']);

    $first->assertCreated()->assertJsonPath('user.role', 'admin')->assertJsonStructure(['token']);
    $second->assertCreated()->assertJsonPath('user.role', 'user');
});

it('logs in with valid credentials and rejects invalid ones', function () {
    User::factory()->create(['email' => 'a@example.com', 'password' => 'secret1']);

    $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'secret1'])
        ->assertOk()->assertJsonStructure(['token', 'user']);
    $this->postJson('/api/login', ['email' => 'a@example.com', 'password' => 'wrong'])
        ->assertUnprocessable();
});

it('lets a user change their vote but keeps a single vote per category', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $a = Nominee::create(['category_id' => $category->id, 'name' => 'A']);
    $b = Nominee::create(['category_id' => $category->id, 'name' => 'B']);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $a->id])->assertOk();
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $b->id])->assertOk();

    $this->getJson('/api/votes/mine')->assertOk()->assertExactJson([$category->id => $b->id]);
});

it('rejects votes for nominees of another category and when voting is closed', function () {
    $one = Category::create(['title' => 'One', 'order' => 0]);
    $two = Category::create(['title' => 'Two', 'order' => 1]);
    $nominee = Nominee::create(['category_id' => $two->id, 'name' => 'A']);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/votes', ['category_id' => $one->id, 'nominee_id' => $nominee->id])->assertUnprocessable();

    Ceremony::create(['title' => 'Gala', 'voting_open' => false]);
    $this->postJson('/api/votes', ['category_id' => $two->id, 'nominee_id' => $nominee->id])->assertUnprocessable();
});

it('limits nominations to four per category', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    Sanctum::actingAs(User::factory()->create());

    foreach (range(1, 4) as $i) {
        $this->postJson('/api/nominees', ['category_id' => $category->id, 'name' => "N$i"])->assertCreated();
    }

    $this->postJson('/api/nominees', ['category_id' => $category->id, 'name' => 'N5'])->assertUnprocessable();
});

it('keeps results sealed for regular users until revealed', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $nominee = Nominee::create(['category_id' => $category->id, 'name' => 'A']);
    $ceremony = Ceremony::create(['title' => 'Gala', 'results_mode' => 'sealed']);
    $voter = User::factory()->create();
    Sanctum::actingAs($voter);
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $nominee->id])->assertOk();

    $this->getJson('/api/results')->assertOk()->assertJsonPath('locked', true)->assertJsonPath('totalVotes', 1);

    $ceremony->update(['revealed' => true]);
    $this->getJson('/api/results')
        ->assertJsonPath('locked', false)
        ->assertJsonPath('categories.0.winners.0', 'A')
        ->assertJsonPath('categories.0.nominees.0.votes', 1);
});

it('restricts admin endpoints to admins', function () {
    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/admin/categories', ['title' => 'X', 'order' => 0])->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson('/api/admin/categories', ['title' => 'X', 'order' => 0])->assertCreated();
    $this->putJson('/api/admin/ceremony', [
        'title' => 'Gala', 'voting_open' => true, 'revealed' => false, 'results_mode' => 'live',
    ])->assertOk()->assertJsonPath('results_mode', 'live');
});

it('cascades deletes from category to nominees and votes', function () {
    Sanctum::actingAs($admin = User::factory()->admin()->create());
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $nominee = Nominee::create(['category_id' => $category->id, 'name' => 'A']);
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $nominee->id])->assertOk();

    $this->deleteJson("/api/admin/categories/{$category->id}")->assertOk();

    expect(Nominee::count())->toBe(0);
    $this->getJson('/api/results')->assertJsonPath('totalVotes', 0);
});
