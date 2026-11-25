<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('watch_items', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->enum('type',['Movie', 'Drama', 'Series', 'Tv Show']);
            $table->integer('release_year');
            $table->text('genre');
            $table->string('country', 100)->nullable();
            $table->string('director_creator', 150)->nullable();
            $table->text('cast_list')->nullable();
            $table->text('synopsis')->nullable();
            $table->longtext('poster', 2000)->nullable();
            $table->integer('duration')->nullable();
            $table->integer('total_episodes')->nullable();
            $table->decimal('rating', 3, 1)->nullable();
            $table->text('review')->nullable();
            // Kolom berikut sudah ada di database produksi (ditambahkan lewat
            // migration lama yang kini tidak ada di repo) -> ikut dibuat di sini
            // supaya instalasi baru & test punya skema yang sama.
            $table->longtext('episodes')->nullable();
            $table->unsignedSmallInteger('free_preview_minutes')->default(10);
            $table->string('trailer_url')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('watch_items');
    }
};
