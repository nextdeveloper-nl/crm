<?php

namespace NextDeveloper\CRM\Jobs\Opportunities;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use NextDeveloper\Communication\Envelopes\NotificationEnvelope;
use NextDeveloper\Communication\Helpers\Communicate;
use NextDeveloper\CRM\Database\Models\Opportunities;
use NextDeveloper\CRM\Database\Models\OpportunitiesPerspective;
use NextDeveloper\CRM\Services\ResponsibleRemindersService;
use NextDeveloper\IAM\Database\Models\Users;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Sends a "please update this opportunity" reminder to the opportunity's responsible person,
 * as an in-app notification and an email. Queued by ResponsibleRemindersService::send(), which
 * has already checked who may send it and recorded it on the opportunity.
 */
class SendResponsibleReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = 60;

    public function __construct(
        private int $opportunityId,
        private int $responsibleId,
        private int $senderId,
        private ?string $note = null
    ) {}

    public function handle(): void
    {
        UserHelper::runAsAdmin(function () {
            $opportunity = Opportunities::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->where('id', $this->opportunityId)
                ->first();

            $responsible = $this->user($this->responsibleId);
            $sender = $this->user($this->senderId);

            if (! $opportunity || ! $responsible || ! $sender) {
                Log::warning('[SendResponsibleReminderJob] Opportunity or user is gone, nothing to send', [
                    'opportunity_id' => $this->opportunityId,
                    'responsible_id' => $this->responsibleId,
                    'sender_id' => $this->senderId,
                ]);

                return;
            }

            $message = self::message($opportunity, $sender, $this->accountName($opportunity), $this->note);
            $communicate = new Communicate($responsible);

            // The channels are sent one by one, so a failing mailer does not stop the in-app
            // notification. Only a failed email retries the job; the notification is created on
            // the first attempt only, so a retry does not duplicate it.
            $errors = [];

            if ($this->attempts() <= 1) {
                try {
                    $communicate->sendNotification('info', $message['notification'], $opportunity);
                } catch (\Throwable $e) {
                    $errors['notification'] = $e->getMessage();
                }
            }

            try {
                $communicate->sendEnvelope(new NotificationEnvelope($responsible, $message['subject'], $message['html']));
            } catch (\Throwable $e) {
                $errors['email'] = $e->getMessage();
            }

            if ($errors) {
                Log::warning('[SendResponsibleReminderJob] Reminder channel failed', [
                    'opportunity_id' => $opportunity->id,
                    'errors' => $errors,
                ]);
            }

            if (isset($errors['email'])) {
                throw new \RuntimeException('Opportunity reminder email could not be sent: '.$errors['email']);
            }
        });
    }

    /**
     * Subject, in-app text and email HTML of the reminder. Everything that comes from users is escaped.
     *
     * @return array{subject: string, notification: string, html: string, url: string}
     */
    public static function message(Opportunities $opportunity, Users $sender, ?string $accountName, ?string $note): array
    {
        $senderName = ResponsibleRemindersService::nameOf($sender);
        $name = (string) $opportunity->name;
        $url = rtrim((string) config('leo.support.panel_url', 'https://cloud.plusclouds.com'), '/')
            .'/crm/opportunity/'.$opportunity->uuid;

        $about = $name.($accountName ? ' ('.$accountName.')' : '');
        $notification = $senderName.' asks you to update this opportunity: '.$about.'.';

        if ($note) {
            $notification .= ' Note: '.$note;
        }

        $html = '<p><strong>'.e($senderName).'</strong> asks you to update this opportunity: <strong>'.e($name).'</strong>'
            .($accountName ? ' ('.e($accountName).')' : '').'.</p>';

        if ($opportunity->opportunity_stage) {
            $html .= '<p>Current stage: '.e($opportunity->opportunity_stage).'</p>';
        }

        if ($note) {
            $html .= '<p>Note from '.e($senderName).':<br>'.nl2br(e($note)).'</p>';
        }

        $html .= '<p><a href="'.e($url).'">Open the opportunity</a></p>';

        return [
            'subject' => $senderName.' asks you to update an opportunity: '.$name,
            'notification' => $notification,
            'html' => $html,
            'url' => $url,
        ];
    }

    private function accountName(Opportunities $opportunity): ?string
    {
        return OpportunitiesPerspective::withoutGlobalScopes()
            ->where('id', $opportunity->id)
            ->value('account_name');
    }

    private function user(int $id): ?Users
    {
        return Users::withoutGlobalScope(AuthorizationScope::class)->where('id', $id)->first();
    }
}
