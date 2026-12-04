<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dk_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('table');
            $table->string('title');
            $table->string('format', 10);
            $table->json('state')->nullable();
            $table->string('status', 20)->default('queued'); // queued | running | done | failed
            $table->unsignedInteger('rows')->default(0);
            $table->string('path')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('dk_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('importer');
            $table->string('file_name');
            $table->string('path');
            $table->json('headers')->nullable();
            $table->json('mapping')->nullable();
            $table->string('mode', 20)->default('create'); // create | upsert
            $table->string('status', 20)->default('uploaded'); // uploaded | queued | running | done | failed
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('failed_path')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dk_imports');
        Schema::dropIfExists('dk_exports');
    }
};
