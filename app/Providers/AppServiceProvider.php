<?php

namespace App\Providers;

use App\Channels\ActionHandlers;
use App\Channels\ChannelManager;
use App\Channels\Data\ActionReply;
use App\Channels\Data\IncomingAction;
use App\Crm\Clients;
use App\Crm\SolvedQuestion;
use App\Crm\TaskBoard;
use App\Crm\TicketTracker;
use App\Llm\LlmManager;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use App\Speech\NeuronAi\NeuronAiSpeech;
use App\Speech\SpeechToText;
use App\Tools\ToolRegistry;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ChannelManager::class);
        $this->app->singleton(LlmManager::class);
        $this->app->singleton(ActionHandlers::class);
        $this->app->bind(SpeechToText::class, NeuronAiSpeech::class);
        $this->app->singleton(ToolRegistry::class, function (Application $app): ToolRegistry {
            $registry = new ToolRegistry;

            foreach ((array) config('bots.tools.builtin') as $class) {
                $registry->register($app->make($class));
            }

            return $registry;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The CRM listens to the bot core, never the other way round: every saved message is filed under a ticket.
        Message::creating(function (Message $message): void {
            $this->app->make(TicketTracker::class)->file($message);
        });

        // A group nobody has sorted yet waits for an admin: no client and no tickets until then.
        Conversation::creating(function (Conversation $conversation): void {
            $this->app->make(Clients::class)->sortNew($conversation);
        });

        $this->app->make(ActionHandlers::class)->register(
            SolvedQuestion::HANDLER,
            fn (Bot $bot, IncomingAction $action): ?ActionReply => $this->app->make(SolvedQuestion::class)->answer($bot, $action),
        );

        $this->app->make(ActionHandlers::class)->register(
            TaskBoard::HANDLER,
            fn (Bot $bot, IncomingAction $action): ?ActionReply => $this->app->make(TaskBoard::class)->answer($bot, $action),
        );
    }
}
