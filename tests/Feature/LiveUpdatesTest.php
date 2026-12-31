<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;

    private User $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $department = Department::factory()->create();
        $this->alice = User::factory()->create(['department_id' => $department->id]);
        $this->bob = User::factory()->create(['department_id' => $department->id]);
    }

    public function test_live_returns_new_notifications_and_unread_counts(): void
    {
        $since = now()->subSecond()->toIso8601String();
        $this->alice->notify(new HrNotification('Shift published', 'Mon 9:00', route('schedule.index'), 'calendar'));
        Message::query()->create(['sender_id' => $this->bob->id, 'channel' => 'general', 'body' => 'Morning!']);

        $this->actingAs($this->alice)->getJson(route('live', ['since' => $since]))
            ->assertOk()
            ->assertJsonPath('unreadNotifications', 1)
            ->assertJsonPath('unreadMessages', 1)
            ->assertJsonPath('notifications.0.title', 'Shift published')
            ->assertJsonStructure(['now', 'notifications' => [['id', 'title', 'body', 'url', 'time']], 'messages']);
    }

    public function test_live_delivers_new_messages_in_the_open_chat_and_marks_them_read(): void
    {
        $channel = Message::directChannel($this->alice->id, $this->bob->id);
        $first = Message::query()->create(['sender_id' => $this->bob->id, 'channel' => $channel, 'body' => 'One']);
        Message::query()->create(['sender_id' => $this->bob->id, 'channel' => $channel, 'body' => 'Two']);

        $this->actingAs($this->alice)->getJson(route('live', ['channel' => $channel, 'after' => $first->id]))
            ->assertOk()
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.body', 'Two')
            ->assertJsonPath('unreadMessages', 0);
    }

    public function test_live_never_leaks_a_chat_you_are_not_part_of(): void
    {
        $outsider = User::factory()->create();
        $channel = Message::directChannel($this->alice->id, $this->bob->id);
        Message::query()->create(['sender_id' => $this->bob->id, 'channel' => $channel, 'body' => 'Private']);

        $this->actingAs($outsider)->getJson(route('live', ['channel' => $channel]))->assertOk()->assertJsonCount(0, 'messages');
    }

    public function test_sending_returns_the_message_so_it_shows_instantly(): void
    {
        $this->actingAs($this->alice)->postJson(route('messages.store'), ['channel' => 'general', 'body' => 'Hello team'])
            ->assertCreated()
            ->assertJsonPath('message.body', 'Hello team')
            ->assertJsonPath('message.mine', true);
    }

    public function test_unread_count_only_counts_other_peoples_messages_after_you_last_read(): void
    {
        Message::query()->create(['sender_id' => $this->alice->id, 'channel' => 'general', 'body' => 'Mine']);
        Message::query()->create(['sender_id' => $this->bob->id, 'channel' => 'general', 'body' => 'Theirs']);
        Message::query()->create(['sender_id' => $this->bob->id, 'channel' => Message::directChannel($this->bob->id, User::factory()->create()->id), 'body' => 'Not for Alice']);

        $this->actingAs($this->alice)->getJson(route('live'))->assertJsonPath('unreadMessages', 1);

        $this->actingAs($this->alice)->get(route('messages.index'))->assertOk();
        $this->travel(1)->seconds();

        $this->actingAs($this->alice)->getJson(route('live'))->assertJsonPath('unreadMessages', 0);
    }

    public function test_guests_cannot_poll(): void
    {
        $this->getJson(route('live'))->assertUnauthorized();
    }

    public function test_the_chat_box_lists_conversations_and_only_marks_the_opened_one_read(): void
    {
        $bob = User::factory()->create(['name' => 'Bob Unread']);
        $channel = Message::directChannel($this->alice->id, $bob->id);
        Message::query()->create(['sender_id' => $bob->id, 'channel' => $channel, 'body' => 'Are you in?']);

        $this->actingAs($this->alice)->getJson(route('messages.index'))->assertOk()
            ->assertJsonPath('conversations.0', ['channel' => $channel, 'title' => 'Bob Unread', 'initials' => 'BU', 'avatar' => null, 'unread' => 1])
            ->assertJsonFragment(['channel' => 'general', 'unread' => 0]);

        $this->getJson(route('messages.index', ['channel' => $channel]))->assertOk()->assertJsonPath('channelTitle', 'Bob Unread')->assertJsonPath('messages.0.body', 'Are you in?');
        $this->getJson(route('messages.index'))->assertJsonPath('conversations.0.unread', 0);

        $this->actingAs(User::factory()->create())->getJson(route('messages.index', ['channel' => $channel]))->assertForbidden();
    }
}
