<?php

declare(strict_types=1);

namespace Botble\SupportTickets\Tables;

use Botble\SupportTickets\Models\StTicket;
use Botble\SupportTickets\Support\SupportTicketsSetting;
use Botble\Table\Abstracts\TableAbstract;
use Botble\Table\Actions\Action;
use Botble\Table\Actions\DeleteAction;
use Botble\Table\BulkActions\DeleteBulkAction;
use Botble\Table\BulkChanges\SelectBulkChange;
use Botble\Table\Columns\CreatedAtColumn;
use Botble\Table\Columns\FormattedColumn;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\Relation as EloquentRelation;
use Illuminate\Database\Query\Builder as QueryBuilder;

class TicketTable extends TableAbstract
{
    public function setup(): void
    {
        $statusKeys = array_keys(StTicket::$statuses);

        $statusFilterChoices = array_merge(
            ['__all__' => trans('plugins/support-tickets::ticket.filter_all')],
            collect($statusKeys)
                ->mapWithKeys(fn (string $k): array => [$k => SupportTicketsSetting::statusLabel($k)])
                ->all()
        );

        $statusValidate = 'nullable|in:__all__,' . implode(',', $statusKeys);

        $this
            ->model(StTicket::class)
            ->addFilters([
                SelectBulkChange::make()
                    ->name('status')
                    ->title(trans('plugins/support-tickets::ticket.filter_status'))
                    ->choices($statusFilterChoices)
                    ->validate($statusValidate),
            ])
            ->onFilterQuery(function (
                EloquentBuilder|QueryBuilder|EloquentRelation $query,
                string $key,
                string $operator,
                ?string $value
            ) {
                if ($key !== 'status') {
                    return false;
                }

                if ($value === null || $value === '' || $value === '__all__') {
                    return $query;
                }

                if (! in_array($value, array_keys(StTicket::$statuses), true)) {
                    return $query;
                }

                return $query->where((new StTicket())->getTable() . '.status', '=', $value);
            })
            ->addActions([
                Action::make('view_reply')
                    ->label(trans('plugins/support-tickets::ticket.view_reply_action'))
                    ->color('primary')
                    ->icon('ti ti-messages')
                    ->url(fn (Action $action) => route('st-tickets.show', ['stTicket' => $action->getItem()->getKey()]))
                    ->permission('st-tickets.show'),
                DeleteAction::make()
                    ->url(fn (Action $action) => route('st-tickets.destroy', ['stTicket' => $action->getItem()->getKey()]))
                    ->permission('st-tickets.destroy'),
            ])
            ->addColumns([
                FormattedColumn::make('ticket_number')
                    ->title(trans('plugins/support-tickets::ticket.ticket_number'))
                    ->getValueUsing(function (FormattedColumn $col) {
                        $t = $col->getItem();

                        return '<a href="' . route('st-tickets.show', ['stTicket' => $t->getKey()]) . '"><code>' . e($t->ticket_number) . '</code></a>';
                    })
                    ->renderUsing(fn (FormattedColumn $col) => $col->getValue()),
                FormattedColumn::make('member_id')
                    ->title(trans('plugins/support-tickets::ticket.member'))
                    ->orderable(false)
                    ->searchable(false)
                    ->getValueUsing(function (FormattedColumn $col) {
                        $m = $col->getItem()->member;

                        return $m ? e($m->name) . '<br><small class="text-muted">' . e($m->email) . '</small>' : '—';
                    })
                    ->renderUsing(fn (FormattedColumn $col) => $col->getValue()),
                FormattedColumn::make('status')
                    ->title(trans('core/base::tables.status'))
                    ->width(140)
                    ->alignCenter()
                    ->getValueUsing(function (FormattedColumn $col) {
                        $s = $col->getItem()->status;
                        $cls = SupportTicketsSetting::statusBadgeClasses($s);
                        $label = e(SupportTicketsSetting::statusLabel($s));

                        return '<span class="' . e($cls) . '">' . $label . '</span>';
                    })
                    ->renderUsing(fn (FormattedColumn $col) => $col->getValue()),
                FormattedColumn::make('priority')
                    ->title(trans('plugins/support-tickets::ticket.priority'))
                    ->width(100)
                    ->alignCenter()
                    ->getValueUsing(function (FormattedColumn $col) {
                        $p = $col->getItem()->priority;

                        return '<span class="badge bg-info text-dark">' . e(trans('plugins/support-tickets::ticket.priorities.' . $p)) . '</span>';
                    })
                    ->renderUsing(fn (FormattedColumn $col) => $col->getValue()),
                FormattedColumn::make('last_activity_at')
                    ->title(trans('plugins/support-tickets::ticket.last_activity'))
                    ->getValueUsing(fn (FormattedColumn $col) => $col->getItem()->last_activity_at?->format('Y-m-d H:i') ?? '—'),
                CreatedAtColumn::make(),
            ])
            ->addBulkActions([
                DeleteBulkAction::make()->permission('st-tickets.destroy'),
            ])
            ->queryUsing(function (EloquentBuilder $q): void {
                $q->with('member')->select([
                    'id', 'ticket_number', 'member_id',
                    'status', 'priority',
                    'last_activity_at', 'created_at',
                ]);
            });
    }
}
