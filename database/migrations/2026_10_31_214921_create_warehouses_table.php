
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
<<<<<<< HEAD
            $table->string('name')->unique();
            $table->string('code')->unique();
            $table->string('status')->default('Active'); // Active, Inactive, Discontinued
=======

            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->text('location')->nullable();

            $table->boolean('is_active')
                ->default(true)
                ->index();

>>>>>>> origin/main
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
