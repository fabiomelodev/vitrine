<?php

namespace App\Notifications;

use App\Models\Store;
use App\Models\User;
use App\Support\StoreTeam;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Convite para a equipe de uma loja. Sem $acceptUrl, a pessoa já tinha conta
 * e foi adicionada direto: o e-mail só avisa e leva ao painel.
 */
class TeamInvitationNotice extends Notification
{
    public function __construct(public Store $store, public User $inviter, public ?string $acceptUrl) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->inviter->name} chamou você para a equipe da {$this->store->name}")
            ->greeting('Você foi convidado(a)!')
            ->line("**{$this->inviter->name}** chamou você para ajudar a cuidar da loja **{$this->store->name}** no ".config('app.name').'.')
            ->line('Na equipe, você acompanha os pedidos, cadastra produtos e vê as métricas da vitrine.');

        if ($this->acceptUrl) {
            return $mail
                ->action('Aceitar convite', $this->acceptUrl)
                ->line('O link vale por '.StoreTeam::INVITE_DAYS.' dias. Se não esperava este convite, é só ignorar o e-mail.');
        }

        return $mail
            ->line('Como você já tem conta, a loja já aparece no seu painel. É só entrar com seu e-mail e senha de sempre.')
            ->action('Abrir o painel', url('painel/'.$this->store->slug));
    }
}
