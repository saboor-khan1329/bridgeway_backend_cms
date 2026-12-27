<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The forms accept 500 characters; a shorter column rejected leads from long ad links. */
    public function up(): void
    {
        Schema::table('inquiries', fn (Blueprint $table) => $table->string('source_url', 500)->nullable()->change());
    }

    /** Left wide on purpose: narrowing it again could cut or reject saved leads. */
    public function down(): void {}
};
