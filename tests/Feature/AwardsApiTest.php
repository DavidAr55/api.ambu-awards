<?php

use App\Models\Category;
use App\Models\Ceremony;
use App\Models\Nominee;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

it('signs in a listed employee with just the employee number', function () {
    User::factory()->create(['employee_number' => '5001']);

    $this->postJson('/api/login', ['employee_number' => '5001'])
        ->assertOk()->assertJsonPath('user.employee_number', '5001')->assertJsonStructure(['token']);
});

it('rejects unknown employee numbers and offers no public registration', function () {
    $this->postJson('/api/login', ['employee_number' => '9999'])->assertUnprocessable();
    $this->postJson('/api/register', ['employee_number' => '9999'])->assertNotFound();

    expect(User::count())->toBe(0);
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
    Sanctum::actingAs(User::factory()->admin()->create());

    foreach (User::factory(4)->create() as $user) {
        $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'user_id' => $user->id])->assertCreated();
    }

    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'user_id' => User::factory()->create()->id])
        ->assertUnprocessable();
});

it('only nominates registered users, once per category, using their name', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $user = User::factory()->admin()->create(['full_name' => 'Ana Prueba']);
    Sanctum::actingAs($user);

    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'name' => 'Nobody'])->assertUnprocessable();
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'user_id' => 999999])->assertUnprocessable();
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'user_id' => $user->id, 'name' => 'Fake'])
        ->assertCreated()->assertJsonPath('name', 'Ana Prueba');
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'user_id' => $user->id])->assertUnprocessable();
});

it('stops nominees from voting in their category but not in others', function () {
    $own = Category::create(['title' => 'Own', 'order' => 0]);
    $other = Category::create(['title' => 'Other', 'order' => 1]);
    $rival = Nominee::create(['category_id' => $own->id, 'user_id' => User::factory()->create()->id]);
    $elsewhere = Nominee::create(['category_id' => $other->id, 'user_id' => User::factory()->create()->id]);
    Sanctum::actingAs($voter = User::factory()->create());
    $this->postJson('/api/votes', ['category_id' => $own->id, 'nominee_id' => $rival->id])->assertOk();

    Nominee::create(['category_id' => $own->id, 'user_id' => $voter->id]);

    $this->getJson('/api/votes/mine')->assertExactJson([]);
    $this->postJson('/api/votes', ['category_id' => $own->id, 'nominee_id' => $rival->id])->assertUnprocessable();
    $this->postJson('/api/votes', ['category_id' => $other->id, 'nominee_id' => $elsewhere->id])->assertOk();
});

it('lists users to organizers only, without their employee numbers', function () {
    $this->getJson('/api/admin/users')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/admin/users')->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->getJson('/api/admin/users')->assertOk()->assertJsonCount(2, 'users')->assertJsonMissingPath('users.0.employee_number');
});

it('lets voters only vote, while organizers can also vote', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $nominee = Nominee::create(['category_id' => $category->id, 'name' => 'A']);
    $vote = ['category_id' => $category->id, 'nominee_id' => $nominee->id];

    Sanctum::actingAs($voter = User::factory()->create());
    $this->postJson('/api/votes', $vote)->assertOk();
    $this->postJson('/api/admin/categories', ['title' => 'X', 'order' => 1])->assertForbidden();
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'user_id' => $voter->id])->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson('/api/votes', $vote)->assertOk();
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
