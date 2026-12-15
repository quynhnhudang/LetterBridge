<?php

declare(strict_types=1);

use App\Models\Document;
use Letterbridge\Domain\Document\DocumentStatus;

beforeEach(function (): void {
    [$household] = householdWith();
    $this->document = Document::factory()->for($household)->create(['status' => DocumentStatus::Reading]);
    $this->statusUrl = route('households.documents.status', [$household, $this->document, 'shown' => 'reading']);
});

it('sends the whole page to the login when the session expired during polling', function (): void {
    // Not signed in: the same as a session that expired while the page was open.
    $response = $this->get($this->statusUrl, ['HX-Request' => 'true']);

    $response->assertUnauthorized()->assertHeader('HX-Redirect', route('login'));
    expect($response->getContent())->toBe('');
});

it('still redirects ordinary requests to the login page', function (): void {
    $this->get($this->statusUrl)->assertRedirect(route('login'));
});

it('gives the same answer for any htmx request, not only the status', function (): void {
    $this->get(route('households.documents.show', [$this->document->household, $this->document]), ['HX-Request' => 'true'])
        ->assertUnauthorized()
        ->assertHeader('HX-Redirect', route('login'));
});
