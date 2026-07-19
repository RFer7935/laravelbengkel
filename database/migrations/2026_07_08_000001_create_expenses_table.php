<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entity_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->string('category'); // Utilitas, Kebersihan, ATK, Konsumsi, Suku Cadang Urgent, Lainnya
            $table->decimal('amount', 12, 2);
            $table->string('allocation_type'); // Andi, Budi, Ceci, Dibagi Rata
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->date('expense_date');
            $table->string('receipt_image')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
