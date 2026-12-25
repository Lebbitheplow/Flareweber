<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddCancelRequestedAtToFlareDeploymentsTable extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('flare_deployments', 'cancel_requested_at')) {
            return;
        }

        Schema::table('flare_deployments', function (Blueprint $table) {
            $table->timestamp('cancel_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('flare_deployments', 'cancel_requested_at')) {
            return;
        }

        Schema::table('flare_deployments', function (Blueprint $table) {
            $table->dropColumn('cancel_requested_at');
        });
    }
}
