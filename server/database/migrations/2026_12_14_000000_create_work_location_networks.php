<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Office networks (ADR 0119): a punch can be shown to be on site by the
     * internet connection it came through, as well as by where the phone was.
     *
     *  - `work_location_networks`: the connections a site's people punch
     *    through. `kind` says how SYNAPSE knows it:
     *      - `address` — an address or range somebody typed, or took from the
     *        connection they were on (`value` is `203.0.113.10`,
     *        `203.0.113.0/28`, `2001:db8:1:2::/64`);
     *      - `hostname` — a name the office's router keeps pointed at itself
     *        (dynamic DNS), looked up when a punch is judged;
     *      - `learned` — an address SYNAPSE saw the site's own kiosk or QR
     *        screen on, or two people punch from inside the fence
     *        (`learned_from`: `kiosk`, `qr_station`, `punches`). It is trusted
     *        while `last_seen_at` is recent, so an address the provider has
     *        since handed to somebody else stops counting by itself.
     *    One of each value per site.
     *  - `work_locations`: whether the site learns its address from its own
     *    devices (on) and from agreeing punches (off) — both its own choice.
     *  - `attendance_punches`: the address a punch came from (`ip_address`),
     *    the network it is matched by (`ip_network`: an IPv4 address whole, an
     *    IPv6 one as its /64), whether that was one of the person's sites'
     *    (`on_network`, null when nothing was checked) and which
     *    (`network_location_id`). Kept whatever the policy says, like the
     *    fence's verdict, so a later change never rewrites where a punch was.
     */
    public function up(): void
    {
        Schema::create('work_location_networks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_location_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('value', 255);
            $table->string('label', 120)->nullable();
            $table->string('learned_from', 12)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['work_location_id', 'kind', 'value']);
            $table->index('organization_id');
        });

        Schema::table('work_locations', function (Blueprint $table) {
            $table->boolean('learn_network_from_devices')->default(true)->after('timezone');
            $table->boolean('learn_network_from_punches')->default(false)->after('learn_network_from_devices');
        });

        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->after('within_geofence');
            $table->string('ip_network', 64)->nullable()->after('ip_address');
            $table->boolean('on_network')->nullable()->after('ip_network');
            $table->foreignId('network_location_id')->nullable()->after('on_network')->constrained('work_locations')->nullOnDelete();

            // Agreeing punches: who else punched from this network, inside this fence, lately.
            $table->index(['work_location_id', 'ip_network', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_punches', function (Blueprint $table) {
            $table->dropIndex(['work_location_id', 'ip_network', 'received_at']);
            $table->dropConstrainedForeignId('network_location_id');
            $table->dropColumn(['ip_address', 'ip_network', 'on_network']);
        });

        Schema::table('work_locations', function (Blueprint $table) {
            $table->dropColumn(['learn_network_from_devices', 'learn_network_from_punches']);
        });

        Schema::dropIfExists('work_location_networks');
    }
};
