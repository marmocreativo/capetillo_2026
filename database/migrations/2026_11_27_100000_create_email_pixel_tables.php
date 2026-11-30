<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajustes generales clave/valor (interruptores del sistema).
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }

        // Un registro por correo (automático) o por pixel generado a mano.
        Schema::create('email_pixels', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('source', 10)->default('system')->index(); // system | manual
            $table->string('mailable')->nullable();
            $table->string('subject')->nullable();
            $table->string('from_email')->nullable();
            $table->string('from_name')->nullable();
            $table->json('to')->nullable();       // [{email, name}]
            $table->json('cc')->nullable();
            $table->json('bcc')->nullable();
            $table->json('reply_to')->nullable();
            $table->text('search_text')->nullable(); // remitente, destinatarios y asunto en texto plano (búsquedas)
            $table->nullableMorphs('related');      // ContactMessage, EventContact...
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();   // confirmado por el servidor SMTP (solo automáticos)
            $table->unsignedInteger('opens_count')->default(0);
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        // Cada vez que el pixel se carga.
        Schema::create('email_pixel_opens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_pixel_id')->constrained('email_pixels')->cascadeOnDelete();
            $table->timestamp('opened_at')->useCurrent();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('device', 20)->nullable();   // mobile | tablet | desktop | unknown
            $table->string('os', 40)->nullable();
            $table->string('browser', 40)->nullable();
            $table->string('kind', 12)->default('direct'); // direct | proxy | automated
            $table->string('note')->nullable();

            $table->index(['email_pixel_id', 'opened_at']);
            $table->index('opened_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_pixel_opens');
        Schema::dropIfExists('email_pixels');
        // 'settings' se deja: puede contener otros ajustes.
    }
};
