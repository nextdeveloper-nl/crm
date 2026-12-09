<?php

namespace NextDeveloper\CRM\Services;

use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use NextDeveloper\Commons\Common\Enums\GenericErrorCodes;
use NextDeveloper\Commons\Database\Models\Comments;
use NextDeveloper\Commons\Services\CommentsService;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Jobs\Opportunities\SendResponsibleReminderJob;
use NextDeveloper\IAM\Database\Models\AccountUsers;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * "Send reminder" on an opportunity: asks the opportunity's responsible person, right now, to
 * update it (in-app notification + email).
 *
 * Unlike a reminder (RemindersService), which the caller schedules for themselves, this is a
 * nudge to somebody else, so:
 *  - the caller must be able to see the opportunity (the CRM role scopes apply to the lookup),
 *  - the receiver is always the opportunity's responsible (iam_user_id), never a free user id,
 *    and must be a member of the caller's current account,
 *  - one reminder per opportunity and responsible per COOLDOWN_MINUTES.
 *
 * Every reminder is recorded as a comment on the opportunity, tagged COMMENT_TAG, so the team
 * sees it in the Comments tab. That comment is also what the cooldown and the
 * "last reminded" status are read from, so no table of its own is needed.
 */
class ResponsibleRemindersService
{
    public const COMMENT_TAG = 'responsible-reminder';

    public const COOLDOWN_MINUTES = 60;

    /**
     * Who would receive a reminder on the opportunity, when the last one was sent and whether
     * the caller can send one now.
     *
     * @return array{
     *     responsible: array{id: string, name: ?string}|null,
     *     can_send: bool,
     *     reason: ?string,
     *     last_sent_at: ?string,
     *     last_sent_by: ?string,
     *     next_allowed_at: ?string
     * }
     */
    public static function status(string $opportunityId): array
    {
        $opportunity = self::findOpportunity($opportunityId);
        $responsible = self::responsibleOf($opportunity);
        $last = $responsible ? self::lastReminder($opportunity, $responsible) : null;
        $nextAllowedAt = $last ? self::nextAllowedAt($last) : null;

        $reason = self::whyNotAllowed($responsible);

        if (! $reason && $nextAllowedAt && $nextAllowedAt->isFuture()) {
            $reason = 'cooldown';
        }

        return [
            'responsible' => $responsible ? [
                'id' => $responsible->uuid,
                'name' => self::nameOf($responsible),
            ] : null,
            'can_send' => $reason === null,
            'reason' => $reason,
            'last_sent_at' => $last?->created_at?->toIso8601String(),
            'last_sent_by' => $last ? self::nameOf(self::user($last->iam_user_id)) : null,
            'next_allowed_at' => $nextAllowedAt?->toIso8601String(),
        ];
    }

    /**
     * Sends the reminder to the opportunity's responsible person and records it on the opportunity.
     * The notification and the email go out from a queued job, so a slow mailer does not hold
     * the request.
     *
     * @return array the status() after sending
     */
    public static function send(string $opportunityId, ?string $note = null): array
    {
        $opportunity = self::findOpportunity($opportunityId);
        $responsible = self::responsibleOf($opportunity);

        match (self::whyNotAllowed($responsible)) {
            'no_responsible' => self::refuse('opportunity', 'This opportunity has no responsible person to remind.'),
            'self' => self::refuse('opportunity', 'You are the responsible person of this opportunity.'),
            'outside_account' => self::refuse('opportunity', 'The responsible person of this opportunity is not a member of your account.'),
            default => null,
        };

        $sender = UserHelper::me();
        $note = trim((string) $note) ?: null;

        // Two clicks at the same time must not both pass the cooldown check.
        $lock = Cache::lock('crm:responsible-reminder:'.$opportunity->id.':'.$responsible->id, 10);

        if (! $lock->get()) {
            self::tooManyRequests('A reminder for this opportunity is being sent right now.');
        }

        try {
            $last = self::lastReminder($opportunity, $responsible);

            if ($last && self::nextAllowedAt($last)->isFuture()) {
                self::tooManyRequests(
                    self::nameOf($responsible).' was already reminded about this opportunity '
                    .$last->created_at->diffForHumans().'. You can send another reminder '
                    .self::nextAllowedAt($last)->diffForHumans().'.'
                );
            }

            self::record($opportunity, $responsible, $sender, $note);
        } finally {
            $lock->release();
        }

        SendResponsibleReminderJob::dispatch($opportunity->id, $responsible->id, $sender->id, $note);

        return self::status($opportunityId);
    }

    /**
     * The text of the comment recorded on the opportunity.
     */
    public static function commentBody(Users $responsible, Users $sender, ?string $note): string
    {
        $body = 'Reminder sent to '.self::nameOf($responsible).' by '.self::nameOf($sender).'.';

        return $note ? $body."\n\n> ".str_replace("\n", "\n> ", $note) : $body;
    }

    /**
     * A display name for a user: full name, else name + surname, else email.
     */
    public static function nameOf(?Users $user): ?string
    {
        if (! $user) {
            return null;
        }

        $name = trim((string) $user->fullname) ?: trim($user->name.' '.$user->surname);

        return $name ?: $user->email;
    }

    /**
     * Why the caller cannot remind this responsible person, or null when they can (cooldown aside).
     */
    private static function whyNotAllowed(?Users $responsible): ?string
    {
        if (! $responsible) {
            return 'no_responsible';
        }

        if ($responsible->id === UserHelper::me()?->id) {
            return 'self';
        }

        // The receiver comes from the opportunity, but the caller can see opportunities of other
        // tenants' customers too: only people of the caller's own account can be nudged.
        $isMember = AccountUsers::withoutGlobalScope(AuthorizationScope::class)
            ->where('iam_user_id', $responsible->id)
            ->where('iam_account_id', UserHelper::currentAccount()?->id)
            ->exists();

        return $isMember ? null : 'outside_account';
    }

    private static function record(Opportunities $opportunity, Users $responsible, Users $sender, ?string $note): void
    {
        $comment = CommentsService::create([
            'body' => self::commentBody($responsible, $sender, $note),
            'object_type' => 'NextDeveloper\\CRM\\Opportunities',
            'object_id' => $opportunity->uuid,
            'iam_user_id' => $sender->id,
            'tags' => [self::COMMENT_TAG, self::responsibleTag($responsible)],
        ]);

        if (! $comment) {
            self::refuse('opportunity', 'We could not record the reminder on this opportunity.');
        }
    }

    /**
     * The latest reminder sent to this responsible person about this opportunity, by anybody.
     * Read without the caller's scopes: the cooldown is per opportunity, not per sender.
     */
    private static function lastReminder(Opportunities $opportunity, Users $responsible): ?Comments
    {
        return Comments::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('object_type', Opportunities::class)
            ->where('object_id', $opportunity->id)
            ->whereRaw('tags @> ARRAY[?, ?]::text[]', [self::COMMENT_TAG, self::responsibleTag($responsible)])
            ->orderByDesc('created_at')
            ->first();
    }

    private static function nextAllowedAt(Comments $last): Carbon
    {
        return $last->created_at->copy()->addMinutes(self::COOLDOWN_MINUTES);
    }

    private static function responsibleTag(Users $responsible): string
    {
        return 'to:'.$responsible->uuid;
    }

    private static function responsibleOf(Opportunities $opportunity): ?Users
    {
        return $opportunity->iam_user_id ? self::user($opportunity->iam_user_id) : null;
    }

    private static function user(?int $id): ?Users
    {
        return $id ? Users::withoutGlobalScope(AuthorizationScope::class)->where('id', $id)->first() : null;
    }

    /**
     * Finds the opportunity through the caller's scopes, so only people who can see it can
     * remind its responsible.
     */
    private static function findOpportunity(string $opportunityId): Opportunities
    {
        $opportunity = Opportunities::where('uuid', $opportunityId)->first();

        if (! $opportunity) {
            throw new HttpResponseException(response()->json([
                'message' => 'We cannot find this opportunity. Maybe you do not have the permission to see it?',
            ], 404));
        }

        return $opportunity;
    }

    private static function refuse(string $field, string $message): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'code' => GenericErrorCodes::VALIDATION_FAILED,
            'errors' => [$field => [$message]],
        ], 422));
    }

    private static function tooManyRequests(string $message): never
    {
        throw new HttpResponseException(response()->json([
            'message' => $message,
            'errors' => ['opportunity' => [$message]],
        ], 429));
    }
}
