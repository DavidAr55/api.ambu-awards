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

it('allows more than four nominees in a category', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    Sanctum::actingAs(User::factory()->admin()->create());

    $six = User::factory(6)->create()->map(fn (User $user) => ['user_id' => $user->id])->all();
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'nominees' => $six])->assertCreated();
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'nominees' => [['user_id' => User::factory()->create()->id]]])
        ->assertCreated();

    expect($category->nominees()->count())->toBe(7);
});

it('nominates several people at once, all or none', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    Sanctum::actingAs(User::factory()->admin()->create());
    [$a, $b, $c, $d] = User::factory(4)->create()->all();
    $nominate = fn (User ...$users) => $this->postJson('/api/admin/nominees', [
        'category_id' => $category->id,
        'nominees' => array_map(fn (User $user) => ['user_id' => $user->id], $users),
    ]);

    $nominate($a, $b)->assertCreated()->assertJsonPath('nominees.1.order', 1);
    $nominate($c, $c)->assertUnprocessable();
    $nominate($c, $a)->assertUnprocessable();
    $nominate()->assertUnprocessable();
    expect(Nominee::count())->toBe(2);

    $nominate($c, $d)->assertCreated()->assertJsonPath('nominees.1.order', 3);
});

it('creates a category together with its nominees, or nothing at all', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    $users = User::factory(5)->create();
    $create = fn (array $ids) => $this->postJson('/api/admin/categories', [
        'title' => 'Best', 'order' => 0, 'nominees' => array_map(fn ($id) => ['user_id' => $id, 'reason' => 'Why'], $ids),
    ]);

    $create([$users[0]->id])->assertUnprocessable();
    $create([$users[0]->id, 999999])->assertUnprocessable();
    expect(Category::count())->toBe(0);

    $create([$users[0]->id, $users[1]->id])->assertCreated()
        ->assertJsonCount(2, 'nominees')->assertJsonPath('nominees.0.reason', 'Why');
});

it('requires at least two nominees to create, keep and vote a category', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    [$a, $b, $c] = User::factory(3)->create()->all();
    $create = fn (array $nominees) => $this->postJson('/api/admin/categories', ['title' => 'Best', 'order' => 0, 'nominees' => $nominees]);

    $create([])->assertUnprocessable();
    $create([['user_id' => $a->id]])->assertUnprocessable();
    expect(Category::count())->toBe(0);
    $create([['user_id' => $a->id], ['user_id' => $b->id]])->assertCreated();

    $category = Category::first();
    [$first, $second] = $category->nominees->all();
    $this->deleteJson("/api/admin/nominees/{$first->id}")->assertUnprocessable();
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'nominees' => [['user_id' => $c->id]]])->assertCreated();
    $this->deleteJson("/api/admin/nominees/{$first->id}")->assertOk();

    // A category left over with a single nominee takes no votes.
    $second->delete();
    $last = $category->nominees()->first();
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $last->id])->assertUnprocessable();
});

it('nominates registered users by their name unless another is given', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $user = User::factory()->admin()->create(['full_name' => 'Ana Prueba']);
    Sanctum::actingAs($user);
    $nominate = fn (array $nominees) => $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'nominees' => $nominees]);

    $nominate([['user_id' => 999999], ['user_id' => $user->id]])->assertUnprocessable();
    $nominate([['user_id' => $user->id], ['user_id' => $user->id, 'name' => 'Anita']])
        ->assertCreated()
        ->assertJsonPath('nominees.0.name', 'Ana Prueba')
        ->assertJsonPath('nominees.1.name', 'Anita');
});

it('nominates the same person several times, but never twice under one name', function () {
    Sanctum::actingAs(User::factory()->admin()->create());
    $user = User::factory()->create(['full_name' => 'Sergio Rosas']);
    $entry = fn (?string $name = null) => ['user_id' => $user->id, 'name' => $name];

    $this->postJson('/api/admin/categories', ['title' => 'Best', 'order' => 0, 'nominees' => [$entry(), $entry('Checho'), $entry('Sina')]])
        ->assertCreated()->assertJsonCount(3, 'nominees');
    $category = Category::first();
    $nominate = fn (array $nominee) => $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'nominees' => [$nominee]]);

    $nominate($entry())->assertUnprocessable();
    $nominate($entry(' checho '))->assertUnprocessable();

    $checho = $category->nominees()->where('name', 'Checho')->first();
    $this->putJson("/api/admin/nominees/{$checho->id}", ['name' => 'Sina'])->assertUnprocessable();
    $this->putJson("/api/admin/nominees/{$checho->id}", ['name' => 'Checho', 'reason' => 'Why'])->assertOk();
    $this->putJson("/api/admin/nominees/{$checho->id}", ['name' => 'El Checho'])->assertOk()->assertJsonPath('name', 'El Checho');

    Sanctum::actingAs($user);
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $checho->id])->assertUnprocessable();
});

it('stops nominees from voting in their category but not in others', function () {
    $own = Category::create(['title' => 'Own', 'order' => 0]);
    $other = Category::create(['title' => 'Other', 'order' => 1]);
    $rival = Nominee::create(['category_id' => $own->id, 'user_id' => User::factory()->create()->id]);
    $elsewhere = Nominee::create(['category_id' => $other->id, 'user_id' => User::factory()->create()->id]);
    Nominee::create(['category_id' => $own->id, 'name' => 'B']);
    Nominee::create(['category_id' => $other->id, 'name' => 'B']);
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
    Nominee::create(['category_id' => $category->id, 'name' => 'B']);
    $vote = ['category_id' => $category->id, 'nominee_id' => $nominee->id];

    Sanctum::actingAs($voter = User::factory()->create());
    $this->postJson('/api/votes', $vote)->assertOk();
    $this->postJson('/api/admin/categories', ['title' => 'X', 'order' => 1])->assertForbidden();
    $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'nominees' => [['user_id' => $voter->id]]])->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->postJson('/api/votes', $vote)->assertOk();
});

it('keeps results sealed for regular users until revealed', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $nominee = Nominee::create(['category_id' => $category->id, 'name' => 'A']);
    Nominee::create(['category_id' => $category->id, 'name' => 'B']);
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
    $this->postJson('/api/admin/categories', [
        'title' => 'X', 'order' => 0, 'nominees' => User::factory(2)->create()->map(fn (User $user) => ['user_id' => $user->id])->all(),
    ])->assertCreated();
    $this->putJson('/api/admin/ceremony', [
        'title' => 'Gala', 'voting_open' => true, 'revealed' => false, 'results_mode' => 'live',
    ])->assertOk()->assertJsonPath('results_mode', 'live');
});

it('cascades deletes from category to nominees and votes', function () {
    Sanctum::actingAs($admin = User::factory()->admin()->create());
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $nominee = Nominee::create(['category_id' => $category->id, 'name' => 'A']);
    Nominee::create(['category_id' => $category->id, 'name' => 'B']);
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $nominee->id])->assertOk();

    $this->deleteJson("/api/admin/categories/{$category->id}")->assertOk();

    expect(Nominee::count())->toBe(0);
    $this->getJson('/api/results')->assertJsonPath('totalVotes', 0);
});

it('nominates guests, who have no employee number, by the name given', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    Sanctum::actingAs(User::factory()->admin()->create());
    $nominate = fn (array $nominees) => $this->postJson('/api/admin/nominees', ['category_id' => $category->id, 'nominees' => $nominees]);

    $nominate([['name' => 'Tío Juan'], ['name' => '']])->assertUnprocessable()->assertJsonValidationErrors('nominees.1.name');
    $nominate([['name' => 'Tío Juan'], ['name' => 'tío juan ']])->assertUnprocessable();
    $nominate([['name' => 'Tío Juan', 'reason' => 'Why'], ['user_id' => User::factory()->create()->id]])
        ->assertCreated()->assertJsonPath('nominees.0.user_id', null)->assertJsonPath('nominees.0.name', 'Tío Juan');

    $this->getJson('/api/board')->assertJsonPath('categories.0.nominees.0.guest', true)->assertJsonPath('categories.0.nominees.1.guest', false);

    $guest = $category->nominees()->first();
    $this->putJson("/api/admin/nominees/{$guest->id}", ['name' => ''])->assertOk()->assertJsonPath('name', 'Tío Juan');

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $guest->id])->assertOk();
});

it('fixes a surprise winner from the ballot or off it, kept secret until revealed', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $a = Nominee::create(['category_id' => $category->id, 'name' => 'A']);
    $b = Nominee::create(['category_id' => $category->id, 'name' => 'B']);
    $ceremony = Ceremony::create(['title' => 'Gala', 'results_mode' => 'live']);
    Sanctum::actingAs($voter = User::factory()->create());
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $a->id])->assertOk();
    $winner = "/api/admin/categories/{$category->id}/surprise-winner";
    $this->putJson($winner, ['nominee_id' => $b->id])->assertForbidden();

    Sanctum::actingAs($admin = User::factory()->admin()->create());
    $this->putJson($winner, [])->assertUnprocessable();
    $this->putJson($winner, ['nominee' => ['reason' => 'Why']])->assertUnprocessable();
    $this->putJson($winner, ['nominee_id' => Nominee::create(['category_id' => Category::create(['title' => 'X'])->id, 'name' => 'X'])->id])
        ->assertUnprocessable();

    // From the ballot: the votes no longer decide.
    $this->putJson($winner, ['nominee_id' => $b->id])->assertOk();
    $this->getJson('/api/results')
        ->assertJsonPath('categories.0.winners', ['B'])
        ->assertJsonPath('categories.0.votedWinners', ['A'])
        ->assertJsonPath('categories.0.surpriseWinner.on_ballot', true);
    $this->getJson('/api/board')->assertJsonPath('categories.0.surpriseWinner.name', 'B');

    // Off the ballot: a guest nobody could vote for, replacing the previous winner.
    $this->putJson($winner, ['nominee' => ['name' => 'Tío Juan', 'reason' => 'Sorpresa']])->assertOk();
    $guest = Nominee::where('is_surprise_winner', true)->sole();
    expect($guest->name)->toBe('Tío Juan')->and($guest->on_ballot)->toBeFalse()->and($b->fresh()->is_surprise_winner)->toBeFalse();
    $this->getJson('/api/results')
        ->assertJsonPath('categories.0.winners', ['Tío Juan'])
        ->assertJsonPath('categories.0.surpriseWinner.on_ballot', false)
        ->assertJsonCount(2, 'categories.0.nominees');

    // Someone off the ballot can still vote in the category.
    $this->putJson($winner, ['nominee' => ['user_id' => $voter->id]])->assertOk()->assertJsonPath('name', $voter->full_name);
    expect(Nominee::find($guest->id))->toBeNull();

    // Voters see neither the winner nor who is off the ballot, even with live results, until revealed.
    Sanctum::actingAs($voter);
    $this->getJson('/api/votes/mine')->assertExactJson([$category->id => $a->id]);
    $offBallot = Nominee::where('on_ballot', false)->sole();
    $this->postJson('/api/votes', ['category_id' => $category->id, 'nominee_id' => $offBallot->id])->assertUnprocessable();
    $this->getJson('/api/board')->assertJsonCount(2, 'categories.0.nominees')->assertJsonMissingPath('categories.0.surpriseWinner');
    $this->getJson('/api/results')->assertJsonPath('categories.0.winners', ['A'])->assertJsonMissingPath('categories.0.surpriseWinner');
    expect($this->getJson('/api/board')->json('nomineeCount'))->toBe(3);

    $ceremony->update(['revealed' => true]);
    $this->getJson('/api/results')->assertJsonPath('categories.0.winners', [$voter->full_name]);

    // Cleared, the votes decide again and whoever was off the ballot is gone.
    Sanctum::actingAs($admin);
    $this->deleteJson($winner)->assertOk();
    $this->getJson('/api/results')->assertJsonPath('categories.0.winners', ['A'])->assertJsonPath('categories.0.surpriseWinner', null);
    expect(Nominee::count())->toBe(3);
});

it('gives a category a song clip that everyone can play and only organizers can change', function () {
    $category = Category::create(['title' => 'Best', 'order' => 0]);
    $song = "/api/admin/categories/{$category->id}/song";
    $clip = ['title' => 'Eye of the Tiger', 'duration' => 30.5, 'audio' => 'data:audio/mpeg;base64,'.base64_encode('ID3 fake mp3')];

    Sanctum::actingAs(User::factory()->create());
    $this->putJson($song, $clip)->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create());
    $this->putJson($song, [...$clip, 'audio' => 'data:audio/wav;base64,'.base64_encode('RIFF')])->assertUnprocessable();
    $this->putJson($song, [...$clip, 'audio' => 'data:audio/mpeg;base64,not base64!'])->assertUnprocessable();
    $this->putJson($song, [...$clip, 'duration' => 120])->assertUnprocessable();
    $this->getJson("/api/categories/{$category->id}/song")->assertNotFound();
    $this->getJson('/api/board')->assertJsonPath('categories.0.song', null);

    $first = $this->putJson($song, $clip)->assertOk()->assertJsonPath('title', 'Eye of the Tiger')->json('version');

    // The board names the clip without carrying the audio; the audio has its own cacheable URL.
    $this->getJson('/api/board')
        ->assertJsonPath('categories.0.song', ['title' => 'Eye of the Tiger', 'duration' => 30.5, 'version' => $first])
        ->assertJsonMissingPath('categories.0.song.audio');
    $this->getJson('/api/results')->assertJsonPath('categories.0.song.version', $first);
    $response = $this->get("/api/categories/{$category->id}/song")->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    expect($response->getContent())->toBe('ID3 fake mp3');

    // Replacing it changes the version, so cached copies are not reused.
    $second = $this->putJson($song, [...$clip, 'title' => 'Otra'])->assertOk()->json('version');
    expect($second)->not->toBe($first);

    // Renaming keeps the audio and its version.
    $this->patchJson($song, ['title' => ''])->assertUnprocessable();
    $this->patchJson($song, ['title' => 'De Madrugá'])->assertOk()->assertJsonPath('version', $second);
    $this->getJson('/api/board')->assertJsonPath('categories.0.song.title', 'De Madrugá');
    expect($this->get("/api/categories/{$category->id}/song")->getContent())->toBe('ID3 fake mp3');

    $this->deleteJson($song)->assertOk();
    $this->getJson('/api/board')->assertJsonPath('categories.0.song', null);
    $this->getJson("/api/categories/{$category->id}/song")->assertNotFound();
    $this->patchJson($song, ['title' => 'Nada'])->assertNotFound();
});

it('tells organizers who has voted without revealing anyone\'s choices', function () {
    $open = Category::create(['title' => 'Open', 'order' => 0]);
    $other = Category::create(['title' => 'Other', 'order' => 1]);
    $empty = Category::create(['title' => 'Not enough nominees', 'order' => 2]);
    [$ana, $beto, $carla] = [
        User::factory()->create(['full_name' => 'Ana']),
        User::factory()->create(['full_name' => 'Beto']),
        User::factory()->create(['full_name' => 'Carla']),
    ];
    $ana_nominee = Nominee::create(['category_id' => $open->id, 'user_id' => $ana->id, 'name' => 'Ana']);
    Nominee::create(['category_id' => $open->id, 'name' => 'Guest']);
    $x = Nominee::create(['category_id' => $other->id, 'name' => 'X']);
    Nominee::create(['category_id' => $other->id, 'name' => 'Y']);
    Nominee::create(['category_id' => $empty->id, 'name' => 'Alone']);

    Sanctum::actingAs($beto);
    $this->postJson('/api/votes', ['category_id' => $open->id, 'nominee_id' => $ana_nominee->id])->assertOk();
    $this->postJson('/api/votes', ['category_id' => $other->id, 'nominee_id' => $x->id])->assertOk();
    Sanctum::actingAs($ana);
    $this->postJson('/api/votes', ['category_id' => $other->id, 'nominee_id' => $x->id])->assertOk();

    $this->getJson('/api/admin/voters')->assertForbidden();

    Sanctum::actingAs(User::factory()->admin()->create(['full_name' => 'Zoe']));
    $voters = collect($this->getJson('/api/admin/voters')->assertOk()->json('voters'))->keyBy('name');

    // Ana is nominated in "Open", so her ballot is just "Other" and she has finished it.
    expect($voters['Ana'])->toMatchArray(['votes' => 1, 'ballot' => 1])
        ->and($voters['Beto'])->toMatchArray(['votes' => 2, 'ballot' => 2])
        ->and($voters['Carla'])->toMatchArray(['votes' => 0, 'ballot' => 2, 'lastVoteAt' => null])
        ->and($voters['Beto']['lastVoteAt'])->not->toBeNull()
        ->and($voters['Beto'])->not->toHaveKey('nominee_id')
        ->and($voters->keys()->all())->toBe(['Ana', 'Beto', 'Carla', 'Zoe']);
});
