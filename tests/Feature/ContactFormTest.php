<?php

use App\Models\ContactMessage;
use Tests\Support\FakeErp;

beforeEach(function () {
    $this->sent = [];
    $this->erp = FakeErp::shop()->on('POST /messages', function ($body) {
        $this->sent[] = $body;

        return [202, ['status' => 'accepted', 'channel' => 'email']];
    });
});

it('shows the message form beside the contact details', function () {
    expect($this->get('/contact')->assertOk()->getContent())
        ->toContain('Get in touch')->toContain('Send us a message')->toContain('name="subject"')->toContain('name="message"')->toContain('01700000000')->toContain('hello@shop.test');
});

it('hands the message to Banij, which keeps it for the shop', function () {
    storefrontPost($this, '/contact', ['name' => 'Karim Rahman', 'phone' => '01812-345678', 'email' => 'Karim@Example.com', 'subject' => 'Size question', 'message' => 'Is the cotton panjabi available in XL?'])
        ->assertRedirect(route('contact'));

    expect($this->sent)->toHaveCount(1)
        ->and($this->sent[0])->toMatchArray([
            'type' => 'contact_message',
            'from' => ['name' => 'Karim Rahman', 'email' => 'karim@example.com', 'phone' => '01812345678'],
            'subject' => 'Size question',
            'message' => 'Is the cotton panjabi available in XL?',
        ])
        ->and(ContactMessage::query()->count())->toBe(0)
        ->and(storefrontFlashes())->toContain("Thanks! Your message has been sent. We'll get back to you soon.");
});

it('keeps the message here when Banij cannot take it just now', function () {
    $this->erp->on('POST /messages', fn () => [409, ['error' => ['code' => 'no_contact_email', 'message' => 'No address']]]);

    storefrontPost($this, '/contact', ['name' => 'Karim Rahman', 'phone' => '01812345678', 'email' => 'karim@example.com', 'subject' => 'Size question', 'message' => 'Is the cotton panjabi available in XL?'])
        ->assertRedirect(route('contact'));

    expect(ContactMessage::query()->sole()->subject)->toBe('Size question')
        ->and(storefrontFlashes())->toContain("Thanks! Your message has been sent. We'll get back to you soon.");
});

it('says what to fix', function () {
    storefrontPost($this, '/contact', ['name' => 'K', 'phone' => '123', 'email' => 'nope', 'message' => 'Hi'])
        ->assertSessionHasErrors(['name', 'phone', 'email', 'subject', 'message']);

    expect(ContactMessage::query()->count())->toBe(0);
});

it('quietly drops a form a bot filled in', function () {
    storefrontPost($this, '/contact', ['name' => 'Bot', 'phone' => '01812345678', 'message' => 'Buy cheap things now!!!', 'website' => 'http://spam.test'])
        ->assertRedirect(route('contact'));

    expect(ContactMessage::query()->count())->toBe(0);
    expect($this->sent)->toBe([]);
});
