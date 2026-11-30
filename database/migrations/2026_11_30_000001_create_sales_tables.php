<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->string('email')->unique();
            $t->string('name')->nullable(); $t->string('store')->nullable(); $t->string('website')->nullable();
            $t->string('owner', 20);
            $t->string('stage', 30)->default('New')->index();
            $t->string('needs_action', 30)->nullable()->index();
            $t->decimal('aov', 10, 2)->nullable(); $t->string('package', 40)->nullable(); $t->decimal('quoted_amount', 10, 2)->nullable();
            $t->boolean('approve_required')->default(false); $t->boolean('review_next')->default(false);
            $t->unsignedTinyInteger('followups_sent')->default(0); $t->timestamp('next_followup_at')->nullable()->index();
            $t->timestamp('last_in_at')->nullable(); $t->timestamp('last_out_at')->nullable();
            $t->string('thread_id')->nullable(); $t->string('thread_subject')->nullable(); $t->string('last_message_id')->nullable();
            $t->string('paylink_id')->nullable(); $t->string('paylink_url')->nullable(); $t->decimal('paylink_amount', 10, 2)->nullable();
            $t->string('final_link_id')->nullable(); $t->string('final_link_url')->nullable(); $t->decimal('final_amount', 10, 2)->nullable(); $t->timestamp('final_paid_at')->nullable();
            $t->timestamp('won_at')->nullable();
            $t->unsignedInteger('sender_lead_no')->nullable()->unique();
            $t->boolean('meet_requested')->default(false);
            $t->unsignedTinyInteger('write_fails')->default(0);
            $t->json('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('messages', function (Blueprint $t) {
            $t->id(); $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('direction', 4); $t->string('kind', 20)->nullable(); $t->string('mailbox')->nullable();
            $t->string('ext_id')->nullable()->unique(); $t->string('message_id')->nullable();
            $t->string('subject')->nullable(); $t->longText('text')->nullable(); $t->longText('html')->nullable();
            $t->timestamp('at');
        });
        Schema::create('drafts', function (Blueprint $t) {
            $t->id(); $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20); $t->string('subject')->nullable(); $t->longText('html'); $t->longText('text');
            $t->string('status', 20)->index(); $t->text('qa_notes')->nullable(); $t->string('technique')->nullable();
            $t->json('meta')->nullable(); $t->timestamp('send_after')->nullable(); $t->timestamp('sent_at')->nullable();
            $t->unsignedTinyInteger('send_fails')->default(0);
            $t->timestamps();
        });
        Schema::create('audits', function (Blueprint $t) {
            $t->id(); $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->string('website')->nullable(); $t->decimal('aov', 10, 2)->nullable();
            $t->json('facts')->nullable(); $t->json('findings')->nullable(); $t->timestamps();
        });
        Schema::create('alerts', function (Blueprint $t) {
            $t->id(); $t->foreignId('lead_id')->nullable(); $t->string('level', 10); $t->text('text');
            $t->boolean('done')->default(false)->index(); $t->boolean('mailed')->default(false); $t->timestamps();
        });
        Schema::create('timeline', function (Blueprint $t) {
            $t->id(); $t->foreignId('lead_id')->nullable()->index(); $t->text('text'); $t->timestamp('at');
        });
        Schema::create('kv', function (Blueprint $t) {
            $t->string('k')->primary(); $t->text('v')->nullable();
        });
        Schema::create('mailboxes', function (Blueprint $t) {
            $t->id(); $t->string('email')->unique(); $t->text('refresh_token')->nullable(); // encrypted
            $t->timestamp('connected_at')->nullable(); $t->text('last_error')->nullable(); $t->timestamps();
        });
        Schema::create('test_mails', function (Blueprint $t) {
            $t->id(); $t->string('mailbox'); $t->string('folder', 10); // inbox | sent
            $t->string('from'); $t->string('from_name')->nullable(); $t->string('to'); $t->string('bcc')->nullable();
            $t->string('subject')->nullable(); $t->longText('text')->nullable(); $t->longText('html')->nullable();
            $t->string('thread_id')->nullable(); $t->string('message_id'); $t->string('in_reply_to')->nullable();
            $t->json('headers')->nullable(); $t->unsignedTinyInteger('attachments')->default(0); $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['test_mails', 'mailboxes', 'kv', 'timeline', 'alerts', 'audits', 'drafts', 'messages', 'leads'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
