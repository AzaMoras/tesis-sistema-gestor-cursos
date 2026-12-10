<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

class InfraestructuraCorreoTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_transporte_de_recuperacion_es_smtp_aunque_el_mailer_general_sea_log(): void
    {
        config(['mail.default' => 'log']);

        $transport = Mail::mailer('recuperacion')->getSymfonyTransport();

        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame(10.0, (float) $transport->getStream()->getTimeout());
    }

    public function test_la_cola_de_correo_publica_despues_del_commit_y_el_worker_la_consume(): void
    {
        config(['mail.mailers.recuperacion' => ['transport' => 'array']]);
        $mailer = Mail::mailer('recuperacion');

        DB::transaction(function (): void {
            $message = (new Mailable)
                ->mailer('recuperacion')
                ->to('prueba@example.test')
                ->subject('Prueba de cola local')
                ->html('<p>Mensaje de prueba</p>');
            Queue::connection('mail')->push(new SendQueuedMailable($message));

            $this->assertDatabaseCount('jobs', 0);
        });

        $this->assertDatabaseHas('jobs', ['queue' => 'mail', 'attempts' => 0]);
        $this->assertSame(0, Artisan::call('queue:work', [
            'connection' => 'mail',
            '--queue' => 'mail',
            '--once' => true,
        ]));
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);

        $transport = $mailer->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $message = $transport->messages()->sole()->getOriginalMessage();
        $this->assertSame('prueba@example.test', $message->getTo()[0]->getAddress());
        $this->assertSame('Prueba de cola local', $message->getSubject());
    }
}
