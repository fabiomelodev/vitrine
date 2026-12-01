@php
    $store = \Filament\Facades\Filament::getTenant();
@endphp
@if ($store instanceof \App\Models\Store && ! request()->routeIs('*assinatura*'))
    @php
        $status = $store->subscription_status;
        $days = $store->trialDaysLeft();
        $url = url('painel/'.$store->slug.'/assinatura');
        // A equipe não acessa a assinatura: vê o aviso sem o botão, e não vê o lembrete do teste.
        $isOwner = \App\Support\StoreTeam::isOwner(auth()->user(), $store);
    @endphp
    @if ($store->card_refused_at && $store->hasSubscription())
        <div style="margin-top: 1.5rem; margin-bottom: 1rem; padding: .75rem 1rem; border-radius: .75rem; background: #FBF1EF; color: #8A2F22; display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; font-size: .875rem">
            @if ($isOwner)
                <span>O pagamento no cartão {{ \App\Actions\Billing\SetupCardBilling::brandLabel($store->card_brand) }}{{ $store->card_last_digits ? ' •••• '.$store->card_last_digits : '' }} foi recusado. Troque o cartão para sua vitrine não sair do ar.</span>
                <a href="{{ $url }}" style="font-weight: 600; text-decoration: underline">Trocar cartão</a>
            @else
                <span>O pagamento da assinatura da loja foi recusado. Avise o(a) dono(a) para a vitrine não sair do ar.</span>
            @endif
        </div>
    @elseif ($isOwner && $status === \App\Enums\SubscriptionStatus::Trialing && ! $store->asaas_subscription_id && $days !== null)
        <div style="margin-top: 1.5rem; margin-bottom: 1rem; padding: .75rem 1rem; border-radius: .75rem; background: #F6EAD7; color: #5C3A10; display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; font-size: .875rem">
            <span>Seu período de teste termina {{ $days === 0 ? 'hoje' : ($days === 1 ? 'amanhã' : "em {$days} dias") }}. Assine para manter sua vitrine no ar.</span>
            <a href="{{ $url }}" style="font-weight: 600; text-decoration: underline">Assinar agora</a>
        </div>
    @elseif ($status === \App\Enums\SubscriptionStatus::PastDue || $store->paidPeriodOverdue())
        @php $blocksAt = $store->blocksAt(); @endphp
        <div style="margin-top: 1.5rem; margin-bottom: 1rem; padding: .75rem 1rem; border-radius: .75rem; background: #FBF1EF; color: #8A2F22; display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between; font-size: .875rem">
            <span>Há um pagamento em atraso. {{ $blocksAt ? 'A vitrine sai do ar em '.$blocksAt->format('d/m/Y').' se não for pago.' : 'Regularize para a vitrine não sair do ar.' }}{{ $isOwner ? '' : ' Avise o(a) dono(a) da loja.' }}</span>
            @if ($isOwner)
                <a href="{{ $url }}" style="font-weight: 600; text-decoration: underline">Ver pagamento</a>
            @endif
        </div>
    @endif
@endif
