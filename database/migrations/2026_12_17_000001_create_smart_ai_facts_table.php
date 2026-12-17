<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Values that change over time (a fee, a contact address), used in
     * knowledge base answers as {{key}}. Rows are never updated: each change
     * adds one, so the table is also the history. The current value is the
     * newest row that has started.
     */
    public function up(): void
    {
        Schema::create('smart_ai_facts', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64);
            $table->json('texts')->nullable();       // language code => text; null = withdrawn
            $table->timestamp('starts_at')->nullable(); // always set; nullable avoids MySQL's implicit defaults
            $table->string('set_by', 100)->nullable();
            $table->timestamps();

            $table->index(['key', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smart_ai_facts');
    }
};
