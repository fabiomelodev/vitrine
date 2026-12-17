<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\AcquisitionChannels\AcquisitionChannelResource;
use App\Models\SiteVisit;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Support\SiteAcquisition;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * "Origem dos cadastros": de onde vêm as visitas do site e as contas novas
 * (Instagram, WhatsApp, Google...), e quantas viraram loja e assinatura.
 */
class AcquisitionReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Origem dos cadastros';

    protected static ?string $title = 'Origem dos cadastros';

    protected static ?string $slug = 'origem-dos-cadastros';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.admin.pages.acquisition-report';

    public const PERIODS = [
        '7' => 'Últimos 7 dias',
        '30' => 'Últimos 30 dias',
        '90' => 'Últimos 90 dias',
        'all' => 'Desde o início',
    ];

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?array $filters): array => self::rows((string) ($filters['period']['value'] ?? '30'))->all())
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Origem')->weight('bold'),
                TextColumn::make('visits')->label('Visitas')->numeric()
                    ->tooltip('Pessoas que abriram o site (cada pessoa conta uma vez por dia)'),
                TextColumn::make('signups')->label('Cadastros')->numeric()
                    ->description(fn (array $record): string => $record['signups_pct']),
                TextColumn::make('stores')->label('Criaram a loja')->numeric(),
                TextColumn::make('paid')->label('Assinaram')->numeric()
                    ->tooltip('Lojas com pelo menos uma mensalidade paga'),
            ])
            ->filters([
                SelectFilter::make('period')->label('Período')->options(self::PERIODS)->default('30')->selectablePlaceholder(false),
            ], layout: FiltersLayout::AboveContent)
            ->emptyStateHeading('Nenhuma visita ou cadastro neste período');
    }

    /**
     * Uma linha por origem (mais visitas primeiro) e o total no fim.
     *
     * @return Collection<int, array{name: string, visits: int, signups: int, signups_pct: string, stores: int, paid: int}>
     */
    public static function rows(string $period = '30'): Collection
    {
        $from = ctype_digit($period) ? now()->subDays((int) $period - 1)->startOfDay() : null;

        $visits = SiteVisit::query()
            ->when($from, fn ($query) => $query->where('date', '>=', $from->toDateString()))
            ->selectRaw('source, COUNT(*) as total')
            ->groupBy('source')
            ->pluck('total', 'source');

        // Contas de lojistas (o admin não veio de divulgação nenhuma).
        $users = User::query()
            ->where('is_super_admin', false)
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->withExists([
                'stores',
                'stores as paid_exists' => fn ($query) => $query->whereHas(
                    'subscriptionPayments',
                    fn ($payments) => $payments->whereIn('status', SubscriptionPayment::PAID_STATUSES),
                ),
            ])
            ->get(['id', 'signup_source', 'created_at']);

        $signups = $users->groupBy(fn (User $user): string => $user->signup_source ?? '');
        $sources = $visits->keys()->merge($signups->keys())->unique();

        $row = function (string $name, int $visitCount, Collection $group): array {
            $signupCount = $group->count();

            return [
                'name' => $name,
                'visits' => $visitCount,
                'signups' => $signupCount,
                'signups_pct' => $visitCount > 0 ? round($signupCount / $visitCount * 100, 1).'% das visitas' : '—',
                'stores' => $group->where('stores_exists', true)->count(),
                'paid' => $group->where('paid_exists', true)->count(),
            ];
        };

        return $sources
            ->map(fn (string $source): array => $row(
                SiteAcquisition::label($source === '' ? null : $source),
                (int) ($visits[$source] ?? 0),
                $signups->get($source, collect()),
            ))
            ->sortByDesc(fn (array $r): array => [$r['visits'], $r['signups']])
            ->values()
            ->when($sources->isNotEmpty(), fn (Collection $rows) => $rows->push($row('Total', (int) $visits->sum(), $users)));
    }

    protected function getViewData(): array
    {
        return [
            'shareLinks' => AcquisitionChannelResource::shareLinks(),
            'channelsUrl' => AcquisitionChannelResource::getUrl(),
        ];
    }
}
