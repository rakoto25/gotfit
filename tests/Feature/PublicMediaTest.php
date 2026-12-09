<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_announcement_images_are_publicly_served(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('annonces/featured.jpg', 'image-content');

        $this->get('/api/media/annonces/featured.jpg')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_unapproved_storage_directories_remain_private(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('private/secret.jpg', 'secret');

        $this->get('/api/media/private/secret.jpg')->assertNotFound();
    }
}
