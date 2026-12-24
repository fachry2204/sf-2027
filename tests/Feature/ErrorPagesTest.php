<?php

namespace Tests\Feature;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    public function test_unknown_url_renders_the_404_page_without_leaking_request_details(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertStatus(404)
            ->assertSee('Halaman tidak ditemukan')
            ->assertSeeText('Ke halaman masuk')
            ->assertDontSee('halaman-yang-tidak-ada') // path, time, account and contact are not echoed back
            ->assertDontSee('Detail untuk dukungan');
    }

    public function test_every_error_view_renders_standalone_and_hides_exception_text(): void
    {
        foreach ([403 => 'Akses ditolak', 419 => 'Sesi berakhir', 429 => 'Terlalu banyak permintaan', 500 => 'Terjadi kesalahan di server'] as $code => $title) {
            $this->view("errors.$code", ['exception' => new HttpException($code, 'rahasia', null, ['Retry-After' => 45])])
                ->assertSee($title)
                ->assertDontSee('rahasia');
        }
    }

    public function test_429_uses_the_retry_after_header(): void
    {
        $this->view('errors.429', ['exception' => new HttpException(429, '', null, ['Retry-After' => 45])])
            ->assertSee('data-seconds="45"', false);
    }
}
