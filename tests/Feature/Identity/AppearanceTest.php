<?php

use App\Modules\Identity\Models\User;

// Q9: the light/dark/system choice is available to guests and signed-in users. The
// server renders the saved choice (the `appearance` cookie) so pages don't flash.
it('renders the saved appearance for guests and signed-in users', function (bool $signedIn) {
    if ($signedIn) {
        $this->actingAs(User::factory()->create());
    }

    $this->withUnencryptedCookie('appearance', 'dark')
        ->get('/')
        ->assertOk()
        ->assertSee('class="dark"', false);

    $this->withUnencryptedCookie('appearance', 'light')
        ->get('/')
        ->assertDontSee('class="dark"', false);
})->with(['guest' => false, 'signed in' => true]);
