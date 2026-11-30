<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Seekhe hue sabak: proposed -> (aapka OK) -> active; retired = band
        Schema::create('lessons', function (Blueprint $t) {
            $t->id();
            $t->string('topic', 32);            // questions, objections, getting_yes, negotiation, closing, rapport, price_pitch, style
            $t->text('text');                   // niyam / technique (email mein kaise use ho)
            $t->text('evidence')->nullable();   // kis data / source se seekha
            $t->string('source', 16);           // own_data | study | owner
            $t->string('status', 16)->default('proposed')->index();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });
        // Asli baatcheet se bane naye cases (purane 768 ke saath judte hain)
        Schema::create('cases', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('message_id')->unique(); // hamara bheja email
            $t->unsignedBigInteger('lead_id')->index();
            $t->string('owner', 16);
            $t->string('kind', 24)->nullable();
            $t->string('technique', 120)->nullable();
            $t->text('said');
            $t->text('answer');
            $t->string('outcome', 32);          // won | replied_yes | replied | no_reply | lost | unsubscribed
            $t->boolean('owner_edited')->default(false);
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('lessons'); Schema::dropIfExists('cases'); }
};
