<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A log of every email sent to a client, with what the mail provider reported back about it, and a
     * record of each time a client opened a document's online page or its PDF.
     */
    public function up(): void
    {
        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->string('to_email');
            $table->string('subject');
            $table->string('status', 20);
            $table->string('status_detail', 500)->nullable();
            $table->string('provider_message_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
        });

        Schema::create('document_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('visitor', 64);
            $table->string('device', 100)->nullable();
            $table->timestamp('viewed_at');

            $table->index(['document_id', 'viewed_at']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->timestamp('first_viewed_at')->nullable();
            $table->timestamp('last_viewed_at')->nullable();
            $table->unsignedInteger('view_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['first_viewed_at', 'last_viewed_at', 'view_count']);
        });

        Schema::dropIfExists('document_views');
        Schema::dropIfExists('email_logs');
    }
};
