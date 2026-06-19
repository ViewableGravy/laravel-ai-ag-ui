<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $conversationsTable = config('ai.conversations.tables.conversations', 'agent_conversations');
        $messagesTable = config('ai.conversations.tables.messages', 'agent_conversation_messages');

        Schema::table($conversationsTable, function (Blueprint $table) {
            $table->string('id', 64)->change();
        });

        Schema::table($messagesTable, function (Blueprint $table) {
            $table->string('id', 64)->change();
            $table->string('conversation_id', 64)->change();
        });
    }

    public function down(): void
    {
        $conversationsTable = config('ai.conversations.tables.conversations', 'agent_conversations');
        $messagesTable = config('ai.conversations.tables.messages', 'agent_conversation_messages');

        Schema::table($conversationsTable, function (Blueprint $table) {
            $table->string('id', 36)->change();
        });

        Schema::table($messagesTable, function (Blueprint $table) {
            $table->string('id', 36)->change();
            $table->string('conversation_id', 36)->change();
        });
    }
};
