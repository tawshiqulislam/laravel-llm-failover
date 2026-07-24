<?php

namespace TawshiqulIslam\LlmFailover\Tests\Unit;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use TawshiqulIslam\LlmFailover\Tests\TestCase;
use TawshiqulIslam\LlmFailover\Traits\HasChronologicalHistory;

class HasChronologicalHistoryTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id');
            $table->string('role')->nullable();
            $table->string('direction')->nullable();
            $table->text('body')->nullable();
            $table->text('content')->nullable();
            $table->unsignedInteger('position')->nullable();
        });
    }

    protected function conversation(): HistoryTestConversation
    {
        return HistoryTestConversation::query()->create();
    }

    public function test_returns_the_most_recent_messages_in_chronological_order(): void
    {
        $conversation = $this->conversation();

        foreach (range(1, 25) as $i) {
            $conversation->messages()->create(['role' => 'user', 'body' => "Message {$i}"]);
        }

        $history = $conversation->getChronologicalHistory($conversation->messages(), 20);

        $this->assertCount(20, $history);
        $this->assertSame('Message 6', $history[0]['content']);
        $this->assertSame('Message 25', $history[19]['content']);
    }

    public function test_role_column_values_map_to_the_correct_llm_roles(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create(['role' => 'user', 'body' => 'From the user']);
        $conversation->messages()->create(['role' => 'assistant', 'body' => 'From the bot']);

        $history = $conversation->getChronologicalHistory($conversation->messages());

        $this->assertSame('user', $history[0]['role']);
        $this->assertSame('assistant', $history[1]['role']);
    }

    public function test_direction_column_maps_inbound_to_user_and_outbound_to_assistant(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create(['direction' => 'inbound', 'body' => 'Customer text']);
        $conversation->messages()->create(['direction' => 'outbound', 'body' => 'Bot reply']);

        $history = $conversation->getChronologicalHistory($conversation->messages());

        $this->assertSame('user', $history[0]['role']);
        $this->assertSame('assistant', $history[1]['role']);
    }

    public function test_direction_takes_precedence_over_role_when_both_exist(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create(['direction' => 'inbound', 'role' => 'assistant', 'body' => 'Hi']);

        $history = $conversation->getChronologicalHistory($conversation->messages());

        $this->assertSame('user', $history[0]['role']);
    }

    public function test_content_column_is_used_when_body_is_absent(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create(['role' => 'user', 'content' => 'Stored in content']);

        $history = $conversation->getChronologicalHistory($conversation->messages());

        $this->assertSame('Stored in content', $history[0]['content']);
    }

    public function test_empty_relation_returns_an_empty_array(): void
    {
        $conversation = $this->conversation();

        $this->assertSame([], $conversation->getChronologicalHistory($conversation->messages()));
    }

    public function test_a_custom_order_column_can_be_used(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create(['role' => 'user', 'body' => 'Third', 'position' => 3]);
        $conversation->messages()->create(['role' => 'user', 'body' => 'First', 'position' => 1]);
        $conversation->messages()->create(['role' => 'user', 'body' => 'Second', 'position' => 2]);

        $history = $conversation->getChronologicalHistory($conversation->messages(), 20, 'position');

        $this->assertSame(['First', 'Second', 'Third'], array_column($history, 'content'));
    }

    public function test_limit_applies_to_the_newest_messages_with_a_custom_order_column(): void
    {
        $conversation = $this->conversation();

        foreach ([5, 1, 4, 2, 3] as $position) {
            $conversation->messages()->create(['role' => 'user', 'body' => "Pos {$position}", 'position' => $position]);
        }

        $history = $conversation->getChronologicalHistory($conversation->messages(), 2, 'position');

        $this->assertSame(['Pos 4', 'Pos 5'], array_column($history, 'content'));
    }

    public function test_primary_key_breaks_ties_in_a_custom_order_column(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create(['role' => 'user', 'body' => 'First', 'position' => 1]);
        $conversation->messages()->create(['role' => 'user', 'body' => 'Second', 'position' => 1]);
        $conversation->messages()->create(['role' => 'user', 'body' => 'Third', 'position' => 1]);

        $history = $conversation->getChronologicalHistory($conversation->messages(), 2, 'position');

        $this->assertSame(['Second', 'Third'], array_column($history, 'content'));
    }

    public function test_explicit_history_order_overrides_an_existing_relation_order(): void
    {
        $conversation = $this->conversation();
        $conversation->messages()->create(['role' => 'user', 'body' => 'First']);
        $conversation->messages()->create(['role' => 'user', 'body' => 'Second']);
        $conversation->messages()->create(['role' => 'user', 'body' => 'Third']);

        $relation = $conversation->messages();
        $relation->orderBy('id');

        $history = $conversation->getChronologicalHistory($relation, 2);

        $this->assertSame(['Second', 'Third'], array_column($history, 'content'));
    }

    public function test_message_limit_must_be_positive(): void
    {
        $conversation = $this->conversation();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('at least 1');

        $conversation->getChronologicalHistory($conversation->messages(), 0);
    }
}

class HistoryTestConversation extends Model
{
    use HasChronologicalHistory;

    protected $table = 'conversations';

    protected $guarded = [];

    public $timestamps = false;

    public function messages(): HasMany
    {
        return $this->hasMany(HistoryTestMessage::class, 'conversation_id');
    }
}

class HistoryTestMessage extends Model
{
    protected $table = 'messages';

    protected $guarded = [];

    public $timestamps = false;
}
