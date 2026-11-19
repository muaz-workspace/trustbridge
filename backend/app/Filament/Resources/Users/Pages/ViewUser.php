<?php

namespace App\Filament\Resources\Users\Pages;

use App\Exceptions\BusinessRuleException;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\IcAccessLogger;
use App\Services\ModerationService;
use App\Services\UserDeletionService;
use Filament\Forms\Components\TextInput;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use App\Filament\Support\Hero;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Flag / Unflag / Suspend / Unsuspend. Only the buttons that make sense for the user's
 * current account status are shown, and each one needs a reason.
 */
class ViewUser extends ViewRecord
{
    protected static string $resource = UserResource::class;

    /**
     * The Identity tab (IC number, photos, video) is part of this page for super admins and reviewers,
     * so opening the page counts as looking at the IC: write it to the IC access log.
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $admin = auth()->user();
        if ($admin->can('review-verifications') && $this->record->verifications()->exists()) {
            app(IcAccessLogger::class)->record($admin, $this->record, 'viewed_user_identity');
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            // Super admins change OTHER staff members' roles (never their own, so one super admin always remains).
            Action::make('changeAdminRole')
                ->label('Change admin role')
                ->icon('heroicon-o-key')
                ->color('gray')
                ->visible(fn (User $record) => $record->isAdmin() && $record->id !== auth()->id() && auth()->user()->can('manage-admins'))
                ->fillForm(fn (User $record) => ['admin_role' => $record->admin_role])
                ->schema([
                    \Filament\Forms\Components\Radio::make('admin_role')->label('Role')->options(User::ADMIN_ROLES)->required(),
                ])
                ->action(function (User $record, array $data) {
                    abort_unless(auth()->user()->can('manage-admins') && $record->id !== auth()->id(), 403);
                    $record->forceFill(['admin_role' => $data['admin_role']])->save();
                    Notification::make()->title("{$record->name} is now: ".User::ADMIN_ROLES[$data['admin_role']])->success()->send();
                    $this->record->refresh();
                }),

            $this->moderationAction('flag', 'Flag', 'warning', 'heroicon-o-flag',
                'The user can still trade, but anyone joining their deal sees a "Flagged by admin" warning.'),
            $this->moderationAction('unflag', 'Unflag', 'gray', 'heroicon-o-flag',
                'Remove the warning. The account goes back to active.'),
            $this->moderationAction('suspend', 'Suspend', 'danger', 'heroicon-o-no-symbol',
                'The user can still log in and see existing deals, but cannot create, join or pay. Deals already holding money stay open for you to refund or release.'),
            $this->moderationAction('unsuspend', 'Unsuspend', 'success', 'heroicon-o-check-circle',
                'The account goes back to active.'),

            $this->authorityRequestAction(),
            $this->deleteAction(),
        ];
    }

    /**
     * Super admin only: the police / a court asked for this user's identity in writing.
     * The request details are saved first, then the disclosure PDF (IC, bank, deals) downloads.
     * Rules and logging: AuthorityDisclosureService.
     */
    private function authorityRequestAction(): Action
    {
        return Action::make('authorityRequest')
            ->label('Authority request')
            ->icon('heroicon-o-building-library')
            ->color('gray')
            ->visible(fn (User $record) => auth()->user()->can('disclose-to-authorities') && ! $record->isAdmin())
            ->modalHeading(fn (User $record) => "Release {$record->name}'s data to the authorities")
            ->modalDescription('Only for an official written request from the police (e.g. CCID), MCMC or a court. '
                .'The PDF contains the IC number and photos, bank account, deals and reports. It is recorded in the IC access log. '
                .'Never send it to a buyer or seller.')
            ->modalSubmitActionLabel('Record and download PDF')
            ->schema([
                \Filament\Forms\Components\Select::make('agency')->label('Authority')->options(\App\Models\AuthorityRequest::AGENCIES)->required(),
                TextInput::make('report_number')->label('Police report / court order number')->required()->maxLength(60)
                    ->placeholder('e.g. KL/012345/26'),
                TextInput::make('request_reference')->label('Reference on the official letter')->required()->maxLength(100),
                TextInput::make('officer_name')->label('Officer name')->required()->maxLength(120),
                TextInput::make('officer_id')->label('Officer badge / staff number')->maxLength(60),
                \Filament\Forms\Components\DatePicker::make('received_on')->label('Request received on')->required()->maxDate(now()),
                \Filament\Forms\Components\Select::make('deal_id')->label('Deal named in the request (optional)')
                    ->options(fn (User $record) => $record->allDeals()->orderByDesc('created_at')->get()
                        ->mapWithKeys(fn ($d) => [$d->id => "{$d->code} · {$d->title} · {$d->status}"])),
                Textarea::make('notes')->maxLength(1000),
                \Filament\Forms\Components\Checkbox::make('confirmed')
                    ->label('I have seen the official written request and checked it is genuine.')
                    ->accepted(),
            ])
            ->action(function (User $record, array $data, \App\Services\AuthorityDisclosureService $disclosure) {
                try {
                    $request = $disclosure->record($record, auth()->user(), $data);
                    $pdf = $disclosure->export($request, auth()->user());
                } catch (BusinessRuleException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return null;
                }

                Notification::make()->title('Request recorded. The disclosure PDF is downloading.')->success()->send();

                return response()->streamDownload(fn () => print($pdf), \App\Services\AuthorityDisclosureService::fileName($request), ['Content-Type' => 'application/pdf']);
            });
    }

    /**
     * Super admin only. The dialog explains what will happen (removed completely, or personal data wiped
     * and deals kept) and lists anything that blocks it. The rules are in UserDeletionService.
     */
    private function deleteAction(): Action
    {
        return Action::make('deleteUser')
            ->label('Delete user')
            ->color('danger')
            ->icon('heroicon-o-trash')
            ->visible(fn (User $record) => auth()->user()->can('delete-users') && ! $record->isAdmin() && ! $record->isDeleted())
            ->modalHeading(fn (User $record) => "Delete {$record->name}?")
            ->modalDescription(function (User $record, UserDeletionService $deletion) {
                $blockers = $deletion->blockers($record, auth()->user());

                return $blockers
                    ? 'Cannot delete yet: '.implode(' ', $blockers)
                    : $deletion->preview($record).' This cannot be undone.';
            })
            ->modalSubmitActionLabel('Delete permanently')
            ->schema([
                Textarea::make('reason')->label('Reason (saved in the deletion log)')->required()->maxLength(1000),
                TextInput::make('confirm')
                    ->label('Type DELETE to confirm')
                    ->required()
                    ->in(['DELETE'])
                    ->validationMessages(['in' => 'Type DELETE in capital letters.']),
            ])
            ->action(function (User $record, array $data, UserDeletionService $deletion) {
                try {
                    $method = $deletion->delete($record, auth()->user(), $data['reason']);
                } catch (BusinessRuleException $e) {
                    Notification::make()->title($e->getMessage())->danger()->persistent()->send();

                    return;
                }

                if ($method === 'removed') {
                    Notification::make()->title('User removed completely.')->success()->send();
                    $this->redirect(UserResource::getUrl('index'));

                    return;
                }

                Notification::make()->title('Personal data wiped. Old deals are kept as "Deleted user #'.$record->id.'".')->success()->send();
                $this->record->refresh();
            });
    }

    private function moderationAction(string $action, string $label, string $color, string $icon, string $description): Action
    {
        return Action::make($action)
            ->label($label)
            ->color($color)
            ->icon($icon)
            ->visible(fn (User $record) => auth()->user()->can('moderate-users') && app(ModerationService::class)->canApply($record, $action))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record) => "{$label} {$record->name}")
            ->modalDescription($description)
            ->schema([
                Textarea::make('reason')->label('Reason (saved in the moderation history)')->required()->maxLength(1000),
            ])
            ->action(function (User $record, array $data, ModerationService $moderation) use ($action, $label) {
                try {
                    $moderation->apply($record, auth()->user(), $action, $data['reason']);
                    Notification::make()->title("{$label}: done.")->success()->send();
                } catch (BusinessRuleException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }

                $this->record->refresh();
            });
    }

    /** Like the app's Profile header: name as the title, photo, status pills, numbers. */
    public function getHeading(): string
    {
        return $this->record->name;
    }

    public function getSubheading(): Htmlable
    {
        $user = $this->record;
        $rating = $user->ratingSummary();
        $pills = [
            Hero::pill($user->isDeleted() ? 'Deleted' : Hero::words($user->verification_status), $user->isDeleted() ? 'gray' : Hero::tone($user->verification_status)),
            Hero::pill('Account '.$user->account_status, Hero::tone($user->account_status)),
        ];
        if ($user->isAdmin()) {
            $pills[] = Hero::pill(User::ADMIN_ROLES[$user->admin_role] ?? 'Admin', 'blue');
        }
        if ($user->location_area) {
            $pills[] = Hero::pill('📍 '.$user->location_area);
        }

        return Hero::make(
            $user->email.($user->phone ? ' · '.\App\Support\Phone::pretty($user->phone) : ''),
            pills: $pills,
            stats: [
                Hero::stat($user->dealsAsSeller()->count(), 'Deals as seller'),
                Hero::stat($user->dealsAsBuyer()->count(), 'Deals as buyer'),
                $rating['average'] !== null ? Hero::stat('★ '.$rating['average'], $rating['count'].' review(s)') : Hero::stat('No reviews', 'Rating'),
                Hero::stat('Joined', $user->created_at->format('j M Y')),
            ],
            avatarUrl: $user->avatarUrl(),
            initials: mb_strtoupper(mb_substr($user->name, 0, 1)),
        );
    }
}
