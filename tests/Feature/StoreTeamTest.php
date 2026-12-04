<?php

namespace Tests\Feature;

use App\Enums\StoreRole;
use App\Enums\SubscriptionStatus;
use App\Filament\Painel\Pages\Team;
use App\Models\Store;
use App\Models\StoreInvitation;
use App\Models\User;
use App\Notifications\TeamInvitationNotice;
use App\Support\StoreTeam;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StoreTeamTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Notification::fake();

        $this->owner = User::factory()->create(['name' => 'Dona Maria']);
        $this->store = Store::create(['name' => 'Loja Equipe', 'slug' => 'loja-equipe', 'whatsapp' => '(11) 98888-7777']);
        $this->store->users()->attach($this->owner, ['role' => StoreRole::Owner->value]);
        $this->store->forceFill(['subscription_status' => SubscriptionStatus::Courtesy])->save();
        $this->store->refresh();
    }

    protected function staff(): User
    {
        $user = User::factory()->create();
        $this->store->users()->attach($user, ['role' => StoreRole::Staff->value]);

        return $user;
    }

    protected function inviteUrl(): string
    {
        $sent = Notification::sent(new AnonymousNotifiable, TeamInvitationNotice::class)->last();
        $this->assertNotNull($sent?->acceptUrl);

        return $sent->acceptUrl;
    }

    public function test_new_person_receives_link_creates_password_and_joins_as_staff(): void
    {
        $this->assertSame(StoreTeam::INVITED, StoreTeam::invite($this->store, 'Nova@Exemplo.com', $this->owner));
        $this->assertDatabaseHas('store_invitations', ['email' => 'nova@exemplo.com']);

        $url = $this->inviteUrl();
        $this->get($url)->assertOk()->assertSee('Loja Equipe')->assertSee('nova@exemplo.com');

        $this->post($url, ['name' => 'Joana', 'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123'])
            ->assertSessionHasErrors('terms');

        $this->post($url, ['name' => 'Joana', 'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123', 'terms' => '1'])
            ->assertRedirect(url('painel/loja-equipe'));

        $user = User::where('email', 'nova@exemplo.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertFalse($user->isOwnerOf($this->store));
        $this->assertTrue($user->canAccessTenant($this->store));

        // O link não vale de novo.
        $this->get($url)->assertNotFound()->assertSee('não vale mais');
    }

    public function test_existing_user_is_added_directly(): void
    {
        $existing = User::factory()->create(['email' => 'ja@exemplo.com']);

        $this->assertSame(StoreTeam::ADDED, StoreTeam::invite($this->store, 'ja@exemplo.com', $this->owner));
        $this->assertTrue($existing->canAccessTenant($this->store));
        $this->assertNull(Notification::sent(new AnonymousNotifiable, TeamInvitationNotice::class)->last()->acceptUrl);

        $this->expectException(ValidationException::class);
        StoreTeam::invite($this->store, 'ja@exemplo.com', $this->owner); // já faz parte
    }

    public function test_limit_of_four_people_counts_pending_invites(): void
    {
        $this->staff();
        $this->staff();
        StoreTeam::invite($this->store, 'tres@exemplo.com', $this->owner);
        StoreTeam::invite($this->store, 'quatro@exemplo.com', $this->owner);

        $this->assertSame(0, StoreTeam::slotsLeft($this->store));

        // Reenviar um convite pendente continua possível.
        StoreTeam::invite($this->store, 'quatro@exemplo.com', $this->owner);
        $this->assertSame(1, StoreInvitation::where('email', 'quatro@exemplo.com')->count());

        try {
            StoreTeam::invite($this->store, 'cinco@exemplo.com', $this->owner);
            $this->fail('Deveria barrar a 5ª pessoa.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Limite de 4', $e->errors()['email'][0]);
        }
    }

    public function test_staff_cannot_open_subscription_settings_or_team(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff);

        $this->get('/painel/loja-equipe/orders')->assertOk();
        $this->get('/painel/loja-equipe/metricas')->assertOk();
        $this->get('/painel/loja-equipe/assinatura')->assertForbidden();
        $this->get('/painel/loja-equipe/equipe')->assertForbidden();
        $this->get('/painel/loja-equipe/profile')->assertNotFound();

        $this->actingAs($this->owner);
        $this->get('/painel/loja-equipe/assinatura')->assertOk();
        $this->get('/painel/loja-equipe/equipe')->assertOk()->assertSee('Dona Maria');
        $this->get('/painel/loja-equipe/profile')->assertOk();
    }

    public function test_blocked_store_shows_notice_to_staff_instead_of_redirect_loop(): void
    {
        $staff = $this->staff();
        $this->store->forceFill(['subscription_status' => SubscriptionStatus::Trialing, 'trial_ends_at' => now()->subDay()])->save();

        $this->actingAs($staff)->get('/painel/loja-equipe/orders')->assertForbidden()->assertSee('Avise o(a) dono(a)', false);
        $this->actingAs($this->owner)->get('/painel/loja-equipe/orders')->assertRedirect(url('painel/loja-equipe/assinatura'));
    }

    public function test_owner_removes_member_and_manages_invites_on_team_page(): void
    {
        $staff = $this->staff();

        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        Filament::setTenant($this->store);

        Livewire::test(Team::class)
            ->set('email', 'convidada@exemplo.com')
            ->call('invite')
            ->assertHasNoErrors()
            ->assertSee('convidada@exemplo.com')
            ->call('removeMember', $staff->getKey());

        $this->assertFalse($staff->canAccessTenant($this->store->fresh()));

        $invite = StoreInvitation::where('email', 'convidada@exemplo.com')->firstOrFail();
        Livewire::test(Team::class)->call('cancelInvite', $invite->getKey());
        $this->assertDatabaseMissing('store_invitations', ['id' => $invite->getKey()]);

        // O(a) dono(a) não pode ser removido(a).
        $this->expectException(ValidationException::class);
        StoreTeam::remove($this->store, $this->owner);
    }

    public function test_one_account_one_store(): void
    {
        // Quem já tem loja não vê "Criar minha loja" e não abre a página.
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('painel'));
        $this->assertFalse(\App\Filament\Painel\Pages\Tenancy\RegisterStore::canView());
        $this->get('/painel/new')->assertNotFound();

        // Quem ainda não tem loja continua podendo criar.
        $this->actingAs(User::factory()->create());
        $this->assertTrue(\App\Filament\Painel\Pages\Tenancy\RegisterStore::canView());

        // Dono de outra loja não pode ser chamado para a equipe.
        $otherOwner = User::factory()->create(['email' => 'dona@outraloja.test']);
        $other = Store::create(['name' => 'Outra', 'slug' => 'outra-loja-x', 'whatsapp' => '(11) 98888-7777']);
        $other->users()->attach($otherOwner, ['role' => StoreRole::Owner->value]);

        try {
            StoreTeam::invite($this->store, 'dona@outraloja.test', $this->owner);
            $this->fail('Deveria barrar quem já tem loja.');
        } catch (ValidationException $e) {
            $this->assertSame(StoreTeam::OTHER_STORE_MESSAGE, $e->errors()['email'][0]);
        }
    }

    public function test_invite_link_refuses_email_that_joined_another_store_meanwhile(): void
    {
        StoreTeam::invite($this->store, 'nova@exemplo.com', $this->owner);
        $url = $this->inviteUrl();

        // Antes de aceitar, a pessoa criou a própria loja com esse e-mail.
        $user = User::factory()->create(['email' => 'nova@exemplo.com']);
        $own = Store::create(['name' => 'Própria', 'slug' => 'loja-propria', 'whatsapp' => '(11) 98888-7777']);
        $own->users()->attach($user, ['role' => StoreRole::Owner->value]);

        $this->get($url)->assertStatus(409)->assertSee('Cada conta participa de uma loja só');
        $this->assertFalse($user->canAccessTenant($this->store));
    }
}
