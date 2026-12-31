<?php

namespace App\Service;

use App\Entity\Department;
use App\Entity\LabelOrder;
use App\Entity\SupplierOrder;
use App\Entity\User;
use App\Service\Mail\AppMailer;
use App\Service\Mail\MailOutboundSettingsStore;
use App\Service\Mail\MailLogKind;
use App\Service\Mail\MailTemplateContentStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Email;

class VerificationEmailService
{
    public function __construct(
        private AppMailer $mailer,
        private MailOutboundSettingsStore $mailOutboundSettings,
        private MailTemplateContentStore $mailTemplateContent,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private string $frontendBaseUrl,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir
    ) {
    }

    public function sendVerificationEmail(User $user): void
    {
        $profile = $user->getProfile();
        if (!$profile) {
            throw $this->vex('no_profile', 'de');
        }

        $token = $user->getEmailVerificationToken();
        $expiresAt = $user->getEmailVerificationExpiresAt();
        if (!$token || !$expiresAt) {
            throw $this->vex('verify_data', 'de');
        }

        $verifyUrl = rtrim($this->frontendBaseUrl, '/') . '/verify?token=' . urlencode($token);
        $locale = $this->mailTemplateContent->resolveMailLocale($profile->getLanguage());
        $expiresText = $this->formatMailExpiresAt($expiresAt, $locale);

        $tpl = $this->mailTemplateContent->getTemplate('auth.verify_email', $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_auth_verify', $locale);
        }

        $vars = [
            'display_name' => $profile->getDisplayName(),
            'verify_url' => $verifyUrl,
            'expires_at' => $expiresText,
        ];
        $subject = $this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars);
        $textBody = $this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars);
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];
        $extraBlock = (string) ($htmlCfg['extra_block'] ?? '');

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($profile->getEmail())
            ->subject($subject)
            ->text($textBody)
            ->html($this->renderFramedMail('verify_email.html', [
                'preheader' => $this->mailPreheader($htmlCfg, $vars),
                'headline' => (string) ($htmlCfg['headline'] ?? ''),
                'greeting_word' => (string) ($htmlCfg['greeting_word'] ?? ''),
                'display_name' => $profile->getDisplayName(),
                'intro' => (string) ($htmlCfg['intro'] ?? ''),
                'extra_block' => $extraBlock,
                'cta_label' => (string) ($htmlCfg['cta_label'] ?? ''),
                'link_hint' => (string) ($htmlCfg['link_hint'] ?? ''),
                'expires_intro' => (string) ($htmlCfg['expires_intro'] ?? ''),
                'verify_url' => $verifyUrl,
                'expires_at' => $expiresText,
                'footer_note' => (string) ($htmlCfg['footer_note'] ?? ''),
            ], ['extra_block'], $locale));

        $this->mailer->send(MailLogKind::context(MailLogKind::stamp($email, 'auth.verify_email'), $user->getId()));
    }

    public function sendPendingEmailChangeVerification(User $user, string $newEmail, string $token, \DateTime $expiresAt): void
    {
        $profile = $user->getProfile();
        if (!$profile) {
            throw $this->vex('no_profile', 'de');
        }

        $verifyUrl = rtrim($this->frontendBaseUrl, '/') . '/verify?token=' . urlencode($token);
        $locale = $this->mailTemplateContent->resolveMailLocale($profile->getLanguage());
        $expiresText = $this->formatMailExpiresAt($expiresAt, $locale);

        $tpl = $this->mailTemplateContent->getTemplate('auth.pending_email_change', $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_pending', $locale);
        }

        $vars = [
            'display_name' => $profile->getDisplayName(),
            'verify_url' => $verifyUrl,
            'expires_at' => $expiresText,
        ];
        $subject = $this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars);
        $textBody = $this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars);
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];
        $extraBlock = (string) ($htmlCfg['extra_block'] ?? '');

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($newEmail)
            ->subject($subject)
            ->text($textBody)
            ->html($this->renderFramedMail('verify_email.html', [
                'preheader' => $this->mailPreheader($htmlCfg, $vars),
                'headline' => (string) ($htmlCfg['headline'] ?? ''),
                'greeting_word' => (string) ($htmlCfg['greeting_word'] ?? ''),
                'display_name' => $profile->getDisplayName(),
                'intro' => (string) ($htmlCfg['intro'] ?? ''),
                'extra_block' => $extraBlock,
                'cta_label' => (string) ($htmlCfg['cta_label'] ?? ''),
                'link_hint' => (string) ($htmlCfg['link_hint'] ?? ''),
                'expires_intro' => (string) ($htmlCfg['expires_intro'] ?? ''),
                'verify_url' => $verifyUrl,
                'expires_at' => $expiresText,
                'footer_note' => (string) ($htmlCfg['footer_note'] ?? ''),
            ], ['extra_block'], $locale));

        $this->mailer->send(MailLogKind::context(MailLogKind::stamp($email, 'auth.pending_email_change'), $user->getId()));
    }

    public function sendDepartmentInviteEmail(
        string $recipientEmail,
        string $recipientName,
        string $inviterName,
        string $departmentName,
        string $inviteUrl,
        string $roleLabel,
        ?string $recipientLocale = null
    ): void {
        $locale = $this->mailTemplateContent->normalizeLocaleParam(trim((string) ($recipientLocale ?? '')));

        $tpl = $this->mailTemplateContent->getTemplate('department.invite', $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_dept', $locale);
        }

        $safeRecipient = trim($recipientName) !== '' ? $recipientName : $recipientEmail;
        $vars = [
            'recipient_name' => $safeRecipient,
            'inviter_name' => $inviterName,
            'department_name' => $departmentName,
            'role_label' => $roleLabel,
            'invite_url' => $inviteUrl,
        ];
        $subject = $this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars);
        $textBody = $this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars);
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];

        $inviteLead = strtr((string) ($htmlCfg['invite_lead_template'] ?? ''), [
            '{{inviter_name}}' => htmlspecialchars($inviterName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{department_name}}' => htmlspecialchars($departmentName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);
        $roleLine = strtr((string) ($htmlCfg['role_line_template'] ?? ''), [
            '{{role_label}}' => htmlspecialchars($roleLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($recipientEmail)
            ->subject($subject)
            ->text($textBody)
            ->html($this->renderFramedMail('department_invite.html', [
                'preheader' => $this->mailPreheader($htmlCfg, $vars),
                'recipient_name' => $safeRecipient,
                'department_name' => $departmentName,
                'greeting_word' => (string) ($htmlCfg['greeting_word'] ?? ''),
                'banner_title' => (string) ($htmlCfg['banner_title'] ?? ''),
                'invite_lead_html' => $inviteLead,
                'role_line_html' => $roleLine,
                'cta_label' => (string) ($htmlCfg['cta_label'] ?? ''),
                'password_hint' => (string) ($htmlCfg['password_hint'] ?? ''),
                'link_hint' => (string) ($htmlCfg['link_hint'] ?? ''),
                'invite_url' => $inviteUrl,
                'footer_note' => (string) ($htmlCfg['footer_note'] ?? ''),
            ], ['invite_lead_html', 'role_line_html'], $locale));

        $this->mailer->send(MailLogKind::stamp($email, 'department.invite'));
    }

    public function sendDepartmentMemberAddedEmail(
        string $recipientEmail,
        string $recipientName,
        string $adderName,
        string $departmentName,
        string $roleLabel,
        string $departmentId,
        bool $isGrossanlass = false,
        ?string $recipientLocale = null
    ): void {
        $locale = $this->mailTemplateContent->normalizeLocaleParam(trim((string) ($recipientLocale ?? '')));

        $tpl = $this->mailTemplateContent->getTemplate('department.member_added', $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_dept_member', $locale);
        }

        $appUrl = $this->buildDepartmentMemberAddedAppUrl($departmentId, $isGrossanlass);
        $safeRecipient = trim($recipientName) !== '' ? $recipientName : $recipientEmail;
        $vars = [
            'recipient_name' => $safeRecipient,
            'adder_name' => $adderName,
            'department_name' => $departmentName,
            'role_label' => $roleLabel,
            'app_url' => $appUrl,
        ];
        $subject = $this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars);
        $textBody = $this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars);
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];

        $addedLead = strtr((string) ($htmlCfg['added_lead_template'] ?? ''), [
            '{{adder_name}}' => htmlspecialchars($adderName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{department_name}}' => htmlspecialchars($departmentName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);
        $roleLine = strtr((string) ($htmlCfg['role_line_template'] ?? ''), [
            '{{role_label}}' => htmlspecialchars($roleLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($recipientEmail)
            ->subject($subject)
            ->text($textBody)
            ->html($this->renderFramedMail('department_member_added.html', [
                'preheader' => $this->mailPreheader($htmlCfg, $vars),
                'recipient_name' => $safeRecipient,
                'department_name' => $departmentName,
                'greeting_word' => (string) ($htmlCfg['greeting_word'] ?? ''),
                'banner_title' => (string) ($htmlCfg['banner_title'] ?? ''),
                'added_lead_html' => $addedLead,
                'role_line_html' => $roleLine,
                'cta_label' => (string) ($htmlCfg['cta_label'] ?? ''),
                'link_hint' => (string) ($htmlCfg['link_hint'] ?? ''),
                'app_url' => $appUrl,
                'footer_note' => (string) ($htmlCfg['footer_note'] ?? ''),
            ], ['added_lead_html', 'role_line_html'], $locale));

        $this->mailer->send(MailLogKind::context(MailLogKind::stamp($email, 'department.member_added'), null, $departmentId));
    }

    public function sendJoinRequestManagerNotification(
        string $recipientEmail,
        string $recipientName,
        string $requesterName,
        string $requesterEmail,
        string $departmentName,
        string $organisationName,
        ?string $message,
        string $reviewUrl,
        ?string $recipientLocale = null,
        string $templateKey = 'join_request.manager_notify',
    ): void {
        $locale = $this->mailTemplateContent->normalizeLocaleParam(trim((string) ($recipientLocale ?? '')));
        $tpl = $this->mailTemplateContent->getTemplate($templateKey, $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_join_mgr', $locale);
        }

        $messageBlock = trim((string) ($message ?? ''));
        $messageLine = $messageBlock !== ''
            ? "\nNachricht: {$messageBlock}\n"
            : '';

        $safeRecipient = trim($recipientName) !== '' ? $recipientName : $recipientEmail;
        $vars = [
            'recipient_name' => $safeRecipient,
            'requester_name' => $requesterName,
            'requester_email' => $requesterEmail,
            'department_name' => $departmentName,
            'organisation_name' => $organisationName,
            'message_line' => $messageLine,
            'review_url' => $reviewUrl,
        ];
        $subject = $this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars);
        $textBody = $this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars);
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];

        $leadHtml = strtr((string) ($htmlCfg['lead_template'] ?? ''), [
            '{{requester_name}}' => htmlspecialchars($requesterName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{requester_email}}' => htmlspecialchars($requesterEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{department_name}}' => htmlspecialchars($departmentName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{organisation_name}}' => htmlspecialchars($organisationName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);
        $messageHtml = $messageBlock !== ''
            ? '<p style="margin:0 0 12px 0;font-size:14px;color:#374151;"><strong>Nachricht:</strong> '
                . htmlspecialchars($messageBlock, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            : '';

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($recipientEmail)
            ->subject($subject)
            ->text($textBody)
            ->html($this->renderFramedMail('join_request_manager.html', [
                'preheader' => $this->mailPreheader($htmlCfg, $vars),
                'recipient_name' => $safeRecipient,
                'greeting_word' => (string) ($htmlCfg['greeting_word'] ?? ''),
                'banner_title' => (string) ($htmlCfg['banner_title'] ?? ''),
                'lead_html' => $leadHtml,
                'message_html' => $messageHtml,
                'cta_label' => (string) ($htmlCfg['cta_label'] ?? ''),
                'link_hint' => (string) ($htmlCfg['link_hint'] ?? ''),
                'review_url' => $reviewUrl,
                'footer_note' => (string) ($htmlCfg['footer_note'] ?? ''),
            ], ['lead_html', 'message_html'], $locale));

        $this->mailer->send(MailLogKind::stamp($email, $templateKey));
    }

    public function sendAdminJoinRequestManagerNotification(
        string $recipientEmail,
        string $recipientName,
        string $requesterName,
        string $requesterEmail,
        string $requestedDepartmentName,
        string $organisationName,
        ?string $parentDepartmentName,
        ?string $message,
        string $reviewUrl,
        ?string $recipientLocale = null,
        string $templateKey = 'admin_join_request.manager_notify',
    ): void {
        $locale = $this->mailTemplateContent->normalizeLocaleParam(trim((string) ($recipientLocale ?? '')));
        $tpl = $this->mailTemplateContent->getTemplate($templateKey, $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_admin_join_mgr', $locale);
        }

        $parentLine = trim((string) ($parentDepartmentName ?? '')) !== ''
            ? "\nUebergeordnete Abteilung: {$parentDepartmentName}\n"
            : '';
        $messageBlock = trim((string) ($message ?? ''));
        $messageLine = $messageBlock !== ''
            ? "\nNachricht: {$messageBlock}\n"
            : '';

        $safeRecipient = trim($recipientName) !== '' ? $recipientName : $recipientEmail;
        $vars = [
            'recipient_name' => $safeRecipient,
            'requester_name' => $requesterName,
            'requester_email' => $requesterEmail,
            'requested_department_name' => $requestedDepartmentName,
            'organisation_name' => $organisationName,
            'parent_line' => $parentLine,
            'message_line' => $messageLine,
            'review_url' => $reviewUrl,
        ];
        $subject = $this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars);
        $textBody = $this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars);
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];

        $leadHtml = strtr((string) ($htmlCfg['lead_template'] ?? ''), [
            '{{requester_name}}' => htmlspecialchars($requesterName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{requester_email}}' => htmlspecialchars($requesterEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{requested_department_name}}' => htmlspecialchars($requestedDepartmentName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            '{{organisation_name}}' => htmlspecialchars($organisationName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ]);
        $parentHtml = trim((string) ($parentDepartmentName ?? '')) !== ''
            ? '<p style="margin:0 0 12px 0;font-size:14px;color:#374151;"><strong>Uebergeordnete Abteilung:</strong> '
                . htmlspecialchars($parentDepartmentName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            : '';
        $messageHtml = $messageBlock !== ''
            ? '<p style="margin:0 0 12px 0;font-size:14px;color:#374151;"><strong>Nachricht:</strong> '
                . htmlspecialchars($messageBlock, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>'
            : '';

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($recipientEmail)
            ->subject($subject)
            ->text($textBody)
            ->html($this->renderFramedMail('join_request_manager.html', [
                'preheader' => $this->mailPreheader($htmlCfg, $vars),
                'recipient_name' => $safeRecipient,
                'greeting_word' => (string) ($htmlCfg['greeting_word'] ?? ''),
                'banner_title' => (string) ($htmlCfg['banner_title'] ?? ''),
                'lead_html' => $leadHtml,
                'message_html' => $parentHtml . $messageHtml,
                'cta_label' => (string) ($htmlCfg['cta_label'] ?? ''),
                'link_hint' => (string) ($htmlCfg['link_hint'] ?? ''),
                'review_url' => $reviewUrl,
                'footer_note' => (string) ($htmlCfg['footer_note'] ?? ''),
            ], ['lead_html', 'message_html'], $locale));

        $this->mailer->send(MailLogKind::stamp($email, $templateKey));
    }

    /** @param ?string $toEmail Login-Adresse, die den Code anforderte (Standard: Hauptadresse) */
    public function sendPasswordResetCode(User $user, string $code, \DateTime $expiresAt, ?string $toEmail = null): void
    {
        $profile = $user->getProfile();
        if (!$profile) {
            throw $this->vex('no_profile_pwd', 'de');
        }

        $locale = $this->mailTemplateContent->resolveMailLocale($profile->getLanguage());
        $expiresText = $this->formatMailExpiresAt($expiresAt, $locale);
        $resetUrl = rtrim($this->frontendBaseUrl, '/') . '/login?' . http_build_query([
            'forgot' => '1',
            'email' => $toEmail ?? $profile->getEmail(),
        ]);

        $tpl = $this->mailTemplateContent->getTemplate('auth.password_reset_code', $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_pwd', $locale);
        }

        $vars = [
            'display_name' => $profile->getDisplayName(),
            'reset_code' => strtoupper($code),
            'expires_at' => $expiresText,
            'reset_url' => $resetUrl,
        ];
        $subject = $this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars);
        $textBody = $this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars);
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($toEmail ?? $profile->getEmail())
            ->subject($subject)
            ->text($textBody)
            ->html($this->renderFramedMail('password_reset_code.html', [
                'preheader' => $this->mailPreheader($htmlCfg, $vars),
                'accent' => '#e11d48',
                'greeting_word' => (string) ($htmlCfg['greeting_word'] ?? ''),
                'display_name' => $profile->getDisplayName(),
                'headline' => (string) ($htmlCfg['headline'] ?? ''),
                'intro' => (string) ($htmlCfg['intro'] ?? ''),
                'code_label' => (string) ($htmlCfg['code_label'] ?? ''),
                'reset_code' => strtoupper($code),
                'expires_intro' => (string) ($htmlCfg['expires_intro'] ?? ''),
                'expires_at' => $expiresText,
                'cta_label' => (string) ($htmlCfg['cta_label'] ?? ''),
                'link_hint' => (string) ($htmlCfg['link_hint'] ?? ''),
                'reset_url' => $resetUrl,
                'instruction' => (string) ($htmlCfg['instruction'] ?? ''),
                'footer_note' => (string) ($htmlCfg['footer_note'] ?? ''),
            ], [], $locale));

        $this->mailer->send(MailLogKind::context(MailLogKind::stamp($email, 'auth.password_reset_code'), $user->getId()));
    }

    /**
     * Sicherheitsmail (Vorlage `security.notification`, docs/authentication-security.md §19). Die Mail-ID setzt der
     * Aufrufer, weil sie im Link «Das war ich nicht» steckt.
     *
     * @param array<string, string> $vars Platzhalter der Ereignistexte (detail, email, count)
     * @param array{occurred_at: \DateTimeInterface, device: ?string, auth_method: ?string} $facts
     */
    public function sendSecurityNotification(
        User $user,
        string $to,
        string $event,
        array $vars,
        array $facts,
        ?string $reportUrl,
        string $mailId,
    ): void {
        $profile = $user->getProfile();
        if (!$profile) {
            throw $this->vex('no_profile', 'de');
        }
        $locale = $this->mailTemplateContent->resolveMailLocale($profile->getLanguage());
        $tpl = $this->mailTemplateContent->getTemplate('security.notification', $locale);
        if ($tpl === null) {
            throw $this->vex('tpl_security', $locale);
        }
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];
        $cfg = static fn (string $key): string => (string) ($htmlCfg[$key] ?? '');

        $vars['display_name'] = $profile->getDisplayName();
        $title = $this->mailTemplateContent->interpolate($cfg('event_' . $event . '_title'), $vars);
        $text = $this->mailTemplateContent->interpolate($cfg('event_' . $event . '_text'), $vars);

        // Reale Systemzeit, angezeigt in APP_MAIL_TIMEZONE wie die übrigen Mails («18.12.2026, 07:28 Uhr»).
        $at = \DateTimeImmutable::createFromInterface($facts['occurred_at'])->setTimezone(new \DateTimeZone($this->resolveMailTimezone($locale)));
        $rows = [[$cfg('label_time'), trim($at->format('d.m.Y, H:i') . ' ' . $cfg('time_suffix'))]];
        if ($facts['device'] !== null) {
            $rows[] = [$cfg('label_device'), $facts['device']];
        }
        if ($facts['auth_method'] !== null) {
            $method = $cfg('auth_method_' . $facts['auth_method']);
            $rows[] = [$cfg('label_auth_method'), $method !== '' ? $method : $facts['auth_method']];
        }
        $footer = $cfg($event === 'new_device' ? 'footer_note_new_device' : 'footer_note');
        $reportText = $reportUrl !== null
            ? $cfg('report_intro') . "\n" . $reportUrl
            : $cfg('report_intro_without_link');

        $textVars = [
            'display_name' => $profile->getDisplayName(),
            'event_title' => $title,
            'event_text' => $text,
            'details' => implode("\n", array_map(static fn (array $r): string => $r[0] . ' ' . $r[1], $rows)),
            'report_block' => $reportText,
            'footer_note' => $footer,
        ];

        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $detailsHtml = '';
        foreach ($rows as [$label, $value]) {
            $detailsHtml .= '<tr><td style="padding:10px 16px;font-size:13px;color:#64748b;white-space:nowrap;vertical-align:top;">' . $esc($label)
                . '</td><td style="padding:10px 16px;font-size:14px;font-weight:600;color:#0f172a;">' . $esc($value) . '</td></tr>';
        }
        if ($reportUrl !== null) {
            $url = $esc($reportUrl);
            $reportHtml = '<p style="margin:0 0 14px 0;font-size:15px;line-height:1.55;color:#334155;">' . $esc($cfg('report_intro')) . '</p>'
                . '<p style="margin:0 0 18px 0;"><a href="' . $url . '" style="display:inline-block;padding:14px 26px;background:#e11d48;color:#ffffff;text-decoration:none;border-radius:999px;font-weight:700;font-size:15px;">'
                . $esc($cfg('report_cta')) . '</a></p>'
                . '<p style="margin:0 0 6px 0;font-size:12px;line-height:1.5;color:#94a3b8;">' . $esc($cfg('link_hint')) . '</p>'
                . '<p style="margin:0;font-size:12px;line-height:1.5;word-break:break-all;"><a href="' . $url . '" style="color:#e11d48;text-decoration:none;">' . $url . '</a></p>';
        } else {
            $reportHtml = '<p style="margin:0;font-size:15px;line-height:1.55;color:#334155;">' . $esc($cfg('report_intro_without_link')) . '</p>';
        }

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($to)
            ->subject($this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $textVars))
            ->text($this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $textVars))
            ->html($this->renderFramedMail('security_notification.html', [
                'preheader' => $title,
                'accent' => '#e11d48',
                'eyebrow' => $cfg('eyebrow'),
                'headline' => $title,
                'greeting_word' => $cfg('greeting_word'),
                'display_name' => $profile->getDisplayName(),
                'intro' => $text,
                'details_html' => $detailsHtml,
                'report_html' => $reportHtml,
                'footer_note' => $footer,
            ], ['details_html', 'report_html'], $locale));
        $email->getHeaders()->addTextHeader(MailLogKind::MAIL_ID_HEADER, $mailId);

        $this->mailer->send(MailLogKind::context(MailLogKind::stamp($email, 'security.' . $event), $user->getId()));
    }

    /**
     * Mail zu Etikettenbestellungen eines Departments (Vorlage `label_order.notification`, Ereignis in event_<ereignis>_title/_text).
     * Codes der Etiketten stehen nie in einer Mail.
     *
     * @param non-empty-list<LabelOrder> $orders
     */
    public function sendLabelOrderNotification(User $user, string $to, string $event, array $orders, string $departmentName, string $url): void
    {
        $locale = $this->mailTemplateContent->resolveMailLocale($user->getProfile()?->getLanguage());
        $tpl = $this->mailTemplateContent->getTemplate('label_order.notification', $locale) ?? throw new \RuntimeException('Mail-Vorlage label_order.notification fehlt');
        $htmlCfg = is_array($tpl['html'] ?? null) ? $tpl['html'] : [];
        $cfg = static fn (string $key): string => (string) ($htmlCfg[$key] ?? '');
        ['title' => $title, 'text' => $text] = $this->labelOrderTexts($user, $event, $orders, $departmentName);
        $rows = [[$cfg('label_department'), $departmentName]];
        foreach ($orders as $order) {
            array_push(
                $rows,
                [$cfg('label_number'), $order->getNumber()],
                [$cfg('label_product'), $order->getProductName()],
                [$cfg('label_amount'), $this->labelOrderAmount($order, $htmlCfg)],
                // Wer nur druckt, sieht keine Preise.
                ...[...($event === 'assigned' ? [] : [[$cfg('label_total'), sprintf('CHF %.2F', $order->getTotalCents() / 100)]]), [$cfg('label_address'), $order->getAddress()]],
            );
        }
        $vars = [
            'display_name' => (string) $user->getProfile()?->getDisplayName(),
            'event_title' => $title,
            'event_text' => $text,
            'details' => implode("\n", array_map(static fn (array $r): string => $r[0] . ' ' . str_replace("\n", ', ', $r[1]), $rows)),
            'order_url' => $url,
            'footer_note' => $cfg('footer_note'),
        ];
        $this->sendOrderMail('label_order.notification', $tpl, $locale, $to, $vars, $rows, $user->getId(), $orders[0]->getDepartmentId());
    }

    /**
     * Mail zu einer Bestellanfrage an eine Lieferantenfirma (Vorlage `supplier_order.notification`).
     *
     * @param User|null $user null = hinterlegte Adresse der Firma ohne Person dahinter
     */
    public function sendSupplierOrderNotification(?User $user, string $to, string $event, SupplierOrder $order, string $companyName, string $departmentName, string $url): void
    {
        $locale = $this->mailTemplateContent->resolveMailLocale($user?->getProfile()?->getLanguage());
        $tpl = $this->mailTemplateContent->getTemplate('supplier_order.notification', $locale) ?? throw new \RuntimeException('Mail-Vorlage supplier_order.notification fehlt');
        $cfg = static fn (string $key): string => (string) ($tpl['html'][$key] ?? '');
        ['title' => $title, 'text' => $text] = $this->supplierOrderTexts($user, $event, $order, $companyName, $departmentName);
        $price = static fn (?int $cents): string => $cents === null ? $cfg('price_open') : sprintf('CHF %.2F', $cents / 100);
        $contact = $order->getContact();
        $rows = array_filter([
            [$cfg('label_number'), $order->getNumber()],
            [$cfg('label_company'), $companyName],
            [$cfg('label_department'), $departmentName],
            [$cfg('label_lines'), implode("\n", array_map(static fn (array $line): string => $line['quantity'] . ' × ' . $line['name'] . ($line['sku'] !== null ? ' (' . $line['sku'] . ')' : '') . ': ' . $price($line['price_cents']), $order->getLines()))],
            [$cfg('label_shipping'), $order->getShippingCents() > 0 ? $price($order->getShippingCents()) : ''],
            [$cfg('label_total'), $price($order->getTotalCents())],
            [$cfg('label_contact'), implode("\n", [$contact['name'], $contact['email'], $contact['phone']])],
            [$cfg('label_address'), $contact['address']],
            [$cfg('label_note'), (string) $order->getNote()],
            [$cfg('label_reply'), (string) $order->getReply()],
        ], static fn (array $row): bool => $row[1] !== '');
        $this->sendOrderMail('supplier_order.notification', $tpl, $locale, $to, [
            'display_name' => $user?->getProfile()?->getDisplayName() ?? $companyName,
            'event_title' => $title,
            'event_text' => $text,
            'details' => implode("\n", array_map(static fn (array $r): string => $r[0] . ' ' . str_replace("\n", ', ', $r[1]), $rows)),
            'order_url' => $url,
            'footer_note' => $cfg('footer_note'),
        ], $rows, $user?->getId(), $order->getDepartmentId());
    }

    /**
     * Texte in der Sprache des Empfängers, für Mail und Nachricht in der App.
     *
     * @return array{title: string, text: string}
     */
    public function supplierOrderTexts(?User $user, string $event, SupplierOrder $order, string $companyName, string $departmentName): array
    {
        $tpl = $this->mailTemplateContent->getTemplate('supplier_order.notification', $this->mailTemplateContent->resolveMailLocale($user?->getProfile()?->getLanguage()));
        $text = fn (string $part): string => $this->mailTemplateContent->interpolate((string) ($tpl['html']['event_' . $event . '_' . $part] ?? ''), ['number' => $order->getNumber(), 'company_name' => $companyName, 'department_name' => $departmentName]);

        return ['title' => $text('title'), 'text' => $text('text')];
    }

    /**
     * Gemeinsamer Rahmen der Bestellmails.
     *
     * @param array<string, mixed> $tpl
     * @param array<string, string> $vars
     * @param array<array{string, string}> $rows Bezeichnung und Wert
     */
    private function sendOrderMail(string $kind, array $tpl, string $locale, string $to, array $vars, array $rows, ?string $userId, string $departmentId): void
    {
        $cfg = static fn (string $key): string => (string) ($tpl['html'][$key] ?? '');
        $esc = static fn (string $v): string => nl2br(htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $detailsHtml = '';
        foreach ($rows as [$label, $value]) {
            // Trennlinie vor jeder Bestellung
            $line = $label === $cfg('label_number') ? 'border-top:1px solid #e2e8f0;' : '';
            $detailsHtml .= '<tr><td style="' . $line . 'padding:10px 8px 10px 16px;font-size:13px;color:#64748b;vertical-align:top;">' . $esc($label)
                . '</td><td style="' . $line . 'padding:10px 16px 10px 8px;font-size:14px;font-weight:600;color:#0f172a;word-break:break-word;">' . $esc($value) . '</td></tr>';
        }

        $email = (new Email())
            ->from($this->mailOutboundSettings->getFromAddressObject())
            ->to($to)
            ->subject($this->mailTemplateContent->interpolate((string) ($tpl['subject'] ?? ''), $vars))
            ->text($this->mailTemplateContent->interpolate((string) ($tpl['text_body'] ?? ''), $vars))
            ->html($this->renderFramedMail('label_order.html', [
                'preheader' => $vars['event_title'],
                'eyebrow' => $cfg('eyebrow'),
                'greeting_word' => $cfg('greeting_word'),
                'cta_label' => $cfg('cta_label'),
                'link_hint' => $cfg('link_hint'),
                'details_html' => $detailsHtml,
            ] + $vars, ['details_html'], $locale));

        $this->mailer->send(MailLogKind::context(MailLogKind::stamp($email, $kind), $userId, $departmentId));
    }

    /** @param array<string, mixed> $texts Immer beide Zahlen: verschiedene Codes und Etiketten. */
    private function labelOrderAmount(LabelOrder $order, array $texts): string
    {
        return $this->mailTemplateContent->interpolate((string) ($texts[$order->getCopies() > 1 ? 'amount_copies' : 'amount'] ?? ''), ['codes' => $order->getCodes(), 'copies' => $order->getCopies(), 'labels' => $order->getQuantity()]);
    }

    /**
     * Texte in der Sprache des Empfängers, für Mail und Nachricht in der App.
     *
     * @param non-empty-list<LabelOrder> $orders
     * @return array{title: string, text: string, orders: string}
     */
    public function labelOrderTexts(User $user, string $event, array $orders, string $departmentName): array
    {
        $tpl = $this->mailTemplateContent->getTemplate('label_order.notification', $this->mailTemplateContent->resolveMailLocale($user->getProfile()?->getLanguage()));
        $more = \count($orders) > 1 ? $this->mailTemplateContent->interpolate((string) ($tpl['html']['more_orders'] ?? ''), ['count' => \count($orders) - 1]) : '';
        $vars = ['number' => trim($orders[0]->getNumber() . ' ' . $more), 'department_name' => $departmentName];
        $text = fn (string $part): string => $this->mailTemplateContent->interpolate((string) ($tpl['html']['event_' . $event . '_' . $part] ?? ''), $vars);

        $lines = array_map(fn (LabelOrder $order): string => $order->getNumber() . ': ' . $this->labelOrderAmount($order, (array) ($tpl['html'] ?? [])) . ', ' . $order->getProductName(), $orders);

        return ['title' => $text('title'), 'text' => $text('text'), 'orders' => implode("\n", $lines)];
    }

    private function vex(string $key, string $locale): \RuntimeException
    {
        return new \RuntimeException($this->mailTemplateContent->getApiString('vex.' . $key, $locale));
    }

    private function resolveMailTimezone(string $locale): string
    {
        $raw = getenv('APP_MAIL_TIMEZONE');
        if (is_string($raw) && trim($raw) !== '') {
            return trim($raw);
        }

        return 'Europe/Zurich';
    }

    private function formatMailExpiresAt(\DateTime $expiresAt, string $locale): string
    {
        $timezone = new \DateTimeZone($this->resolveMailTimezone($locale));
        $localized = (clone $expiresAt)->setTimezone($timezone);

        return $localized->format('d.m.Y, H:i') . ' Uhr (' . $timezone->getName() . ')';
    }

    /**
     * @param array<string, mixed> $htmlCfg
     * @param array<string, string> $vars
     */
    private function mailPreheader(array $htmlCfg, array $vars): string
    {
        $raw = (string) ($htmlCfg['preheader'] ?? $htmlCfg['headline'] ?? $htmlCfg['banner_title'] ?? '');

        return $this->mailTemplateContent->interpolate($raw, $vars);
    }

    /**
     * @param array<string, string> $variables
     * @param list<string> $unescapedKeys
     */
    private function renderFramedMail(string $bodyFile, array $variables, array $unescapedKeys, string $locale): string
    {
        $accent = trim((string) ($variables['accent'] ?? ''));
        if ($accent === '' || !preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
            $accent = '#10b981';
        }
        $brand = $this->buildBrandHeaderHtml($locale);
        $body = $this->renderHtmlTemplate($bodyFile, $variables, $unescapedKeys, $locale);

        return $this->renderHtmlTemplate('_frame.html', [
            'preheader' => (string) ($variables['preheader'] ?? ''),
            'accent' => $accent,
            'brand_header_html' => $brand,
            'body_html' => $body,
            'footer_note' => (string) ($variables['footer_note'] ?? ''),
        ], ['brand_header_html', 'body_html'], $locale);
    }

    /**
     * @param list<string> $unescapedKeys Platzhalter, die bereits sicheres HTML enthalten (z. B. Logo-Block)
     */
    private function renderHtmlTemplate(string $templateFile, array $variables, array $unescapedKeys = [], string $locale = 'de'): string
    {
        $fullPath = $this->projectDir . '/templates/emails/' . $templateFile;
        if (!is_file($fullPath) || !is_readable($fullPath)) {
            $msg = $this->mailTemplateContent->interpolate(
                $this->mailTemplateContent->getApiString('vex.html_not_found', $locale),
                ['file' => $templateFile]
            );
            throw new \RuntimeException($msg);
        }

        $template = file_get_contents($fullPath);
        if ($template === false) {
            $msg = $this->mailTemplateContent->interpolate(
                $this->mailTemplateContent->getApiString('vex.html_unreadable', $locale),
                ['file' => $templateFile]
            );
            throw new \RuntimeException($msg);
        }

        $raw = array_flip($unescapedKeys);
        $replace = [];
        foreach ($variables as $key => $value) {
            $replace['{{' . $key . '}}'] = isset($raw[$key])
                ? (string) $value
                : htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return strtr($template, $replace);
    }

    /**
     * EMC-Badge wie in der App; optional MAILER_BRAND_LOGO_URL (HTTPS).
     */
    private function buildBrandHeaderHtml(string $locale): string
    {
        $alt = htmlspecialchars($this->mailTemplateContent->getSharedString('brand_logo_alt', $locale), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $raw = getenv('MAILER_BRAND_LOGO_URL');
        $url = is_string($raw) ? trim($raw) : '';
        $mark = '<div style="width:44px;height:44px;background:#10b981;border-radius:12px;color:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:800;letter-spacing:-0.4px;line-height:44px;text-align:center;">EMC</div>';
        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) && str_starts_with(strtolower($url), 'https://')) {
            $safe = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $mark = '<img src="' . $safe . '" alt="' . $alt . '" width="44" height="44" style="display:block;border:0;border-radius:12px;" />';
        }

        return '<table role="presentation" cellspacing="0" cellpadding="0"><tr>'
            . '<td style="padding-right:12px;vertical-align:middle;">' . $mark . '</td>'
            . '<td style="vertical-align:middle;font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:800;letter-spacing:-0.03em;color:#064e3b;">eMatChef</td>'
            . '</tr></table>';
    }

    /** Login mit Redirect ins Ziel (wie Join-Einladungen). */
    public function buildAppLoginRedirectUrl(string $targetPath): string
    {
        $path = str_starts_with($targetPath, '/') ? $targetPath : '/' . $targetPath;

        return rtrim($this->frontendBaseUrl, '/') . '/login?' . http_build_query([
            'redirect' => $path,
        ], '', '&', \PHP_QUERY_RFC3986);
    }

    public function buildInviteRegisterUrl(string $pendingPath, string $email, Department $department): string
    {
        $path = str_starts_with($pendingPath, '/') ? $pendingPath : '/' . $pendingPath;

        $query = [
            'register' => '1',
            'email' => $email,
            'org_id' => $department->getOrganisationId(),
            'org_name' => $department->getOrganisation()->getName(),
            'dept_name' => $department->getName(),
            'redirect' => $path,
        ];
        $pendingQuery = parse_url($path, PHP_URL_QUERY);
        if (is_string($pendingQuery) && $pendingQuery !== '') {
            parse_str($pendingQuery, $pendingParams);
            foreach (['join_code', 'invite_role', 'invite_email', 'invite_id', 'department_id', 'auto_join'] as $key) {
                $value = $pendingParams[$key] ?? null;
                if (is_string($value) && $value !== '') {
                    $query[$key] = $value;
                }
            }
        }

        return rtrim($this->frontendBaseUrl, '/') . '/login?' . http_build_query(
            $query,
            '',
            '&',
            \PHP_QUERY_RFC3986
        );
    }

    public function buildDepartmentMemberAddedAppUrl(string $departmentId, bool $isGrossanlass = false): string
    {
        $targetPath = $isGrossanlass
            ? '/' . $departmentId . '/ga/dashboard'
            : '/' . $departmentId . '/dep/dashboard';

        return $this->buildAppLoginRedirectUrl($targetPath);
    }
}
