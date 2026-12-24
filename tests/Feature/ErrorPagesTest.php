<?php

namespace Tests\Feature;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_unknown_url_renders_the_404_page_with_a_reference_code(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertStatus(404)
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee('Detail untuk dukungan')
            ->assertSeeText('Ke halaman masuk');
    }

    public function test_every_error_view_renders_standalone(): void
    {
        foreach ([403 => 'Akses ditolak', 419 => 'Sesi berakhir', 429 => 'Terlalu banyak permintaan', 500 => 'Terjadi kesalahan di server'] as $code => $title) {
            $this->view("errors.$code", ['exception' => new HttpException($code, 'rahasia', null, ['Retry-After' => 45])])
                ->assertSee($title)
                ->assertDontSee('rahasia'); // exception text is for admins with view-logging only
        }
    }

    public function test_429_uses_the_retry_after_header(): void
    {
        $this->view('errors.429', ['exception' => new HttpException(429, '', null, ['Retry-After' => 45])])
            ->assertSee('data-seconds="45"', false);
    }

    public function test_reference_code_is_stable_within_a_request_and_looks_right(): void
    {
        $first = \App\Support\ErrorRef::get();
        $this->assertMatchesRegularExpression('/^DS-[A-HJKMNP-Z2-9]{4}-[A-HJKMNP-Z2-9]{4}$/', $first);
        $this->assertSame($first, \App\Support\ErrorRef::get());
    }

    public function test_tokens_in_the_path_are_masked(): void
    {
        $token = '123e4567-e89b-12d3-a456-426614174000';
        $this->get("/sign/publishing/$token/tidak-ada")->assertStatus(404)->assertDontSee($token);
    }
}
