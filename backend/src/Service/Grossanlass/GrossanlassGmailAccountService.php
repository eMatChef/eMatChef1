<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassGmailAccount;
use App\Entity\DepartmentGrossanlassGmailUnmatched;
use App\Entity\DepartmentGrossanlassInquiry;
use App\Entity\DepartmentGrossanlassMailTemplate;
use App\Entity\User;
use App\Service\Auth\GoogleOAuthException;
use App\Service\Crypto\SecretBox;
use App\Service\Grossanlass\Mailbox\GrossanlassMailboxProvider;
use App\Service\Grossanlass\Mailbox\GrossanlassMailboxRegistry;
use App\Service\Grossanlass\Mailbox\MailboxMessage;
use App\Util\Id\IdRegistry;
use App\Util\IdGenerator;
use Doctrine\ORM\EntityManagerInterface;

final class GrossanlassGmailAccountService
{
    /** @var list<string> */
    public const REPLY_KINDS = [
        DepartmentGrossanlassMailTemplate::KIND_PRAEZISIEREN,
        DepartmentGrossanlassMailTemplate::KIND_ZUSAGE_OK,
        DepartmentGrossanlassMailTemplate::KIND_DANK_ABSAGE,
        DepartmentGrossanlassMailTemplate::KIND_NICHT_GENOMMEN,
        DepartmentGrossanlassMailTemplate::KIND_NACHFASSEN,
        DepartmentGrossanlassMailTemplate::KIND_NEHMEN,
    ];

    /** Nehmen / nicht nehmen / Zusage / Absage — MW + CMW. Präzisieren / Nachfassen: Postfach. */
    public const TAKE_REPLY_KINDS = [
        DepartmentGrossanlassMailTemplate::KIND_NEHMEN,
        DepartmentGrossanlassMailTemplate::KIND_NICHT_GENOMMEN,
        DepartmentGrossanlassMailTemplate::KIND_ZUSAGE_OK,
        DepartmentGrossanlassMailTemplate::KIND_DANK_ABSAGE,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private GrossanlassAccessService $access,
        private GmailOAuthClient $oauth,
        private GrossanlassGmailApi $gmail,
        private GrossanlassMailboxRegistry $mailboxes,
        private GrossanlassMailMergeService $merge,
        private SecretBox $secrets,
        private GrossanlassProcurementService $procurement,
        private GrossanlassCommitmentService $commitments,
        private GrossanlassInquiryMaterialPdf $materialPdf,
        private GrossanlassMailAttachmentService $mailAttachments,
        private GrossanlassPlaceGeocoder $geocoder,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function status(Department $department, User $user): array
    {
        $this->assertSeeMailSettings($department, $user);
        $account = $this->findAccount($department, $user);
        $providerId = $account?->getProvider() ?? 'gmail';
        $provider = $this->mailboxes->get($providerId);

        return [
            'oauth_configured' => $this->mailboxes->get('gmail')->isConfigured(),
            'redirect_uri' => $this->mailboxes->get('gmail')->redirectUri(),
            'connected' => $account instanceof DepartmentGrossanlassGmailAccount,
            'provider' => $account?->getProvider(),
            'provider_label' => $account instanceof DepartmentGrossanlassGmailAccount ? $provider->label() : null,
            'providers' => $this->mailboxes->catalog(),
            'email' => $account?->getEmail(),
            'connected_at' => $account?->getConnectedAt()->format(\DateTimeInterface::ATOM),
            'settings_path' => '/' . $department->getId() . '/ga/activity-settings/inquiry-email',
        ];
    }

    public function connectUrl(Department $department, User $user): string
    {
        $this->assertConnectGmail($department, $user);
        if (!$this->oauth->isConfigured()) {
            throw new GoogleOAuthException('not_configured', 'Google OAuth is not configured');
        }

        return $this->oauth->buildAuthorizationUrl('pending');
    }

    /**
     * @return array<string, mixed>
     */
    public function completeConnect(Department $department, User $user, string $code, string $providerId = 'gmail'): array
    {
        $this->assertConnectGmail($department, $user);
        $provider = $this->mailboxes->get($providerId);
        if (!$provider->isConfigured()) {
            throw new \RuntimeException($provider->label() . ' ist nicht eingerichtet.');
        }
        $tokens = $provider->exchangeCode($code);
        $account = $this->findAccount($department, $user);
        $isNew = !$account instanceof DepartmentGrossanlassGmailAccount;
        if ($isNew) {
            if (!$tokens['refresh_token']) {
                throw new \RuntimeException($provider->label() . ' hat kein Refresh-Token geliefert. Zugriff im Konto entfernen und erneut verbinden.');
            }
            $account = new DepartmentGrossanlassGmailAccount();
            $account->setDepartment($department);
            $account->setUser($user);
            $this->entityManager->persist($account);
        }
        $account->setProvider($provider->id());
        $account->setEmail($tokens['email']);
        $account->setConnectedAt(new \DateTime());
        $account->setAccessTokenEnc($this->secrets->encrypt($tokens['access_token']));
        $account->setAccessExpiresAt(new \DateTime('+' . max(60, $tokens['expires_in'] - 30) . ' seconds'));
        if ($tokens['refresh_token']) {
            $account->setRefreshTokenEnc($this->secrets->encrypt($tokens['refresh_token']));
        } elseif ($account->getRefreshTokenEnc() === '') {
            throw new \RuntimeException($provider->label() . ' hat kein Refresh-Token geliefert. Zugriff im Konto entfernen und erneut verbinden.');
        }
        $this->entityManager->flush();
        $this->merge->ensureDefaults($department);

        return $this->status($department, $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function disconnect(Department $department, User $user): array
    {
        $this->assertConnectGmail($department, $user);
        $account = $this->findAccount($department, $user);
        if ($account instanceof DepartmentGrossanlassGmailAccount) {
            try {
                $this->mailbox($account)->revokeRefreshToken($this->secrets->decrypt($account->getRefreshTokenEnc()));
            } catch (\Throwable) {
            }
            $this->entityManager->remove($account);
            $this->entityManager->flush();
        }

        return $this->status($department, $user);
    }

    /** Trennt alle Postfächer des Anlasses (Abschluss): Zugriff beim Anbieter widerrufen, soweit möglich, dann löschen. */
    public function disconnectAll(Department $department): int
    {
        $count = 0;
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassGmailAccount::class)->findBy(['departmentId' => $department->getId()]) as $account) {
            try {
                $this->mailbox($account)->revokeRefreshToken($this->secrets->decrypt($account->getRefreshTokenEnc()));
            } catch (\Throwable) {
            }
            $this->entityManager->remove($account);
            ++$count;
        }
        $this->entityManager->flush();

        return $count;
    }

    /**
     * @return array{labels: list<array{name: string, exists: bool, gmail_id: string|null}>}
     */
    public function labelOverview(Department $department, User $user): array
    {
        $this->assertMailbox($department, $user);
        $account = $this->requireAccount($department, $user);
        $this->assertFolders($account);
        $token = $this->gmail->accessToken($account);
        $this->entityManager->flush();
        $this->refreshGmailLabelMap($account, $token);
        $this->entityManager->flush();

        return $this->labelPayload($department, $user, $account);
    }

    /**
     * @return array{
     *     labels: list<array{name: string, exists: bool, gmail_id: string|null}>,
     *     gmail_labels: list<string>,
     *     suggested_root: string,
     *     gmail_routing: array<string, mixed>,
     *     category_names: list<string>,
     *     categories_imported: int
     * }
     */
    public function importLabels(Department $department, User $user, string $root): array
    {
        $this->assertMailbox($department, $user);
        $account = $this->requireAccount($department, $user);
        $this->assertFolders($account);
        $token = $this->gmail->accessToken($account);
        $this->entityManager->flush();
        $this->refreshGmailLabelMap($account, $token);
        $gmailNames = array_keys($account->getLabelMap());
        $root = trim($root);
        if ($root === '') {
            $root = GrossanlassGmailRouting::suggestRoot($gmailNames, $department->getName());
        }
        $current = $this->merge->getGmailRouting($department);
        $imported = GrossanlassGmailRouting::importFromGmail(
            $gmailNames,
            $root,
            $current['reference_prefix'],
        );
        $this->merge->saveGmailRouting($department, $imported);
        $categoryNames = GrossanlassGmailRouting::inquiryCategoryNames(
            $gmailNames,
            $imported['label_root'],
            $imported['label_inquiries'],
        );
        $categoriesCreated = 0;
        try {
            $categoriesCreated = $this->procurement->ensureTopLevelCategories($department, $user, $categoryNames);
        } catch (\Throwable) {
            $categoriesCreated = 0;
        }
        $this->entityManager->flush();

        return array_merge($this->labelPayload($department, $user, $account), [
            'category_names' => $categoryNames,
            'categories_imported' => $categoriesCreated,
        ]);
    }

    /**
     * @return array{labels: list<array{name: string, exists: bool, gmail_id: string|null}>, created: int, renamed: int}
     */
    public function syncLabels(Department $department, User $user): array
    {
        $this->assertMailbox($department, $user);
        $account = $this->requireAccount($department, $user);
        $this->assertFolders($account);
        $token = $this->gmail->accessToken($account);
        $this->entityManager->flush();
        $this->refreshGmailLabelMap($account, $token);
        $wanted = $this->configuredLabelNames($department, $user);
        $renamed = $this->renameSingleOrphan($account, $token, $wanted);
        $before = $account->getLabelMap();
        $this->ensureLabelIds($account, $token, $wanted);
        $created = 0;
        $after = $account->getLabelMap();
        foreach ($wanted as $name) {
            if ($name !== '' && !isset($before[$name]) && isset($after[$name])) {
                ++$created;
            }
        }
        $this->entityManager->flush();

        return [
            'labels' => $this->labelRows($department, $user, $account),
            'created' => $created,
            'renamed' => $renamed,
        ] + $this->labelPayload($department, $user, $account);
    }

    public function syncLabelsIfConnected(Department $department, User $user): void
    {
        $account = $this->findAccount($department, $user);
        if (!$account instanceof DepartmentGrossanlassGmailAccount || !$this->usesFolders($account)) {
            return;
        }
        try {
            $this->syncLabels($department, $user);
        } catch (\Throwable) {
        }
    }

    public function renameCategoryPackagePath(Department $department, User $user, string $fromRel, string $toRel): void
    {
        $fromRel = GrossanlassGmailRouting::sanitizePath($fromRel);
        $toRel = GrossanlassGmailRouting::sanitizePath($toRel);
        if ($fromRel === '' || $toRel === '' || $fromRel === $toRel) {
            return;
        }
        $account = $this->findAccount($department, $user);
        if (!$account instanceof DepartmentGrossanlassGmailAccount || !$this->usesFolders($account)) {
            return;
        }
        try {
            $this->assertMailbox($department, $user);
            $token = $this->gmail->accessToken($account);
            $this->entityManager->flush();
            $routing = $this->merge->getGmailRouting($department);
            if (!$routing['label_by_package']) {
                return;
            }
            $root = GrossanlassGmailRouting::resolveRoot($routing, $department->getName());
            $inquiries = $routing['label_inquiries'];
            $packageParent = $inquiries !== '' ? $root . '/' . $inquiries : $root;
            $fromFull = $packageParent . '/' . $fromRel;
            $toFull = $packageParent . '/' . $toRel;
            $map = $account->getLabelMap();
            $original = $map;
            foreach ($original as $name => $id) {
                if ($name !== $fromFull && !str_starts_with($name, $fromFull . '/')) {
                    continue;
                }
                $newName = $toFull . substr($name, strlen($fromFull));
                if ($newName === $name || !is_string($id) || $id === '') {
                    continue;
                }
                try {
                    $this->gmail->renameLabel($token, $id, $newName);
                } catch (\Throwable) {
                    continue;
                }
                unset($map[$name]);
                $map[$newName] = $id;
            }
            $account->setLabelMap($map);
            $this->entityManager->flush();
        } catch (\Throwable) {
        }
    }

    /**
     * @param array{name?: string, parent_name?: string|null} $category
     */
    public function ensureCategoryPackageLabels(Department $department, User $user, array $category): void
    {
        $account = $this->findAccount($department, $user);
        if (!$account instanceof DepartmentGrossanlassGmailAccount || !$this->usesFolders($account)) {
            return;
        }
        $path = GrossanlassMailMergeService::categoryPackagePathFromRow($category);
        if ($path === '') {
            return;
        }
        try {
            $this->assertMailbox($department, $user);
            $token = $this->gmail->accessToken($account);
            $this->entityManager->flush();
            $routing = $this->merge->getGmailRouting($department);
            $names = GrossanlassGmailRouting::labelNames($routing, $department->getName(), [$path]);
            $this->ensureLabelIds($account, $token, $names);
            $this->entityManager->flush();
        } catch (\Throwable) {
        }
    }

    /**
     * Move Gmail threads from deleted package labels onto the replacement package.
     *
     * @param list<string> $fromRels
     * @param list<string> $inquiryIds
     */
    public function retargetPackageLabels(
        Department $department,
        User $user,
        array $fromRels,
        string $toRel,
        array $inquiryIds,
    ): void {
        $toRel = GrossanlassGmailRouting::sanitizePath($toRel);
        $fromRels = array_values(array_unique(array_filter(
            array_map(static fn (string $rel) => GrossanlassGmailRouting::sanitizePath($rel), $fromRels),
            static fn (string $rel) => $rel !== '',
        )));
        if ($toRel === '' || $fromRels === []) {
            return;
        }
        $account = $this->findAccount($department, $user);
        if (!$account instanceof DepartmentGrossanlassGmailAccount || !$this->usesFolders($account)) {
            return;
        }
        try {
            $this->assertMailbox($department, $user);
            $token = $this->gmail->accessToken($account);
            $this->entityManager->flush();
            $routing = $this->merge->getGmailRouting($department);
            if (!$routing['label_by_package']) {
                return;
            }
            $root = GrossanlassGmailRouting::resolveRoot($routing, $department->getName());
            $inquiriesLabel = $routing['label_inquiries'];
            $packageParent = $inquiriesLabel !== '' ? $root . '/' . $inquiriesLabel : $root;
            $addNames = GrossanlassGmailRouting::labelNames($routing, $department->getName(), [$toRel]);
            $add = $this->ensureLabelIds($account, $token, $addNames);
            $removeNames = [];
            foreach ($fromRels as $fromRel) {
                if ($fromRel === $toRel) {
                    continue;
                }
                $removeNames[] = $packageParent . '/' . $fromRel;
            }
            $map = $account->getLabelMap();
            $remove = [];
            foreach ($removeNames as $name) {
                if (isset($map[$name]) && is_string($map[$name]) && $map[$name] !== '') {
                    $remove[] = $map[$name];
                }
            }
            $threadIds = [];
            foreach ($inquiryIds as $inquiryId) {
                if (!is_string($inquiryId) || $inquiryId === '') {
                    continue;
                }
                $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($inquiryId);
                if (!$inquiry instanceof DepartmentGrossanlassInquiry
                    || $inquiry->getDepartmentId() !== $department->getId()
                ) {
                    continue;
                }
                $threadId = $inquiry->getGmailThreadId();
                if (is_string($threadId) && $threadId !== '') {
                    $threadIds[$threadId] = true;
                }
                $wanted = $this->ensureLabelIds(
                    $account,
                    $token,
                    $this->merge->gmailLabelNames($department, $inquiry),
                );
                if ($threadId) {
                    try {
                        $this->gmail->modifyThreadLabels($token, $threadId, $wanted, $remove);
                    } catch (\Throwable) {
                    }
                }
            }
            foreach ($remove as $labelId) {
                try {
                    foreach ($this->gmail->listThreadIdsByLabel($token, $labelId) as $orphanThreadId) {
                        if (isset($threadIds[$orphanThreadId])) {
                            continue;
                        }
                        $this->gmail->modifyThreadLabels($token, $orphanThreadId, $add, $remove);
                    }
                } catch (\Throwable) {
                }
            }
            $this->deletePackageLabels($account, $token, $removeNames);
            $this->entityManager->flush();
        } catch (\Throwable) {
        }
    }

    /**
     * Drop Gmail package labels after an empty category delete.
     *
     * @param list<string> $fromRels
     */
    public function removePackageLabels(Department $department, User $user, array $fromRels): void
    {
        $fromRels = array_values(array_unique(array_filter(
            array_map(static fn (string $rel) => GrossanlassGmailRouting::sanitizePath($rel), $fromRels),
            static fn (string $rel) => $rel !== '',
        )));
        if ($fromRels === []) {
            return;
        }
        $account = $this->findAccount($department, $user);
        if (!$account instanceof DepartmentGrossanlassGmailAccount || !$this->usesFolders($account)) {
            return;
        }
        try {
            $this->assertMailbox($department, $user);
            $token = $this->gmail->accessToken($account);
            $this->entityManager->flush();
            $routing = $this->merge->getGmailRouting($department);
            if (!$routing['label_by_package']) {
                return;
            }
            $root = GrossanlassGmailRouting::resolveRoot($routing, $department->getName());
            $inquiriesLabel = $routing['label_inquiries'];
            $packageParent = $inquiriesLabel !== '' ? $root . '/' . $inquiriesLabel : $root;
            $names = [];
            foreach ($fromRels as $fromRel) {
                $names[] = $packageParent . '/' . $fromRel;
            }
            $this->deletePackageLabels($account, $token, $names);
            $this->entityManager->flush();
        } catch (\Throwable) {
        }
    }

    /**
     * @param list<string> $ids
     * @param array<string, array{subject?: string, body?: string, pdf_items?: list<mixed>}> $overrides
     * @return list<array<string, mixed>>
     */
    public function createDrafts(Department $department, User $user, array $ids, array $overrides = []): array
    {
        $this->assertCreateMailDrafts($department, $user);
        $account = $this->requireAccount($department, $user);
        $token = $this->gmail->accessToken($account);
        $this->entityManager->flush();
        $updated = [];
        $skipped = [];
        foreach ($ids as $id) {
            if (!is_string($id) || $id === '') {
                continue;
            }
            $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($id);
            if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
                continue;
            }
            if (!$inquiry->isReadyForMail()) {
                $skipped[] = $inquiry->getName();
                continue;
            }
            $merged = $this->merge->preview($department, $inquiry, DepartmentGrossanlassMailTemplate::KIND_ANFRAGE);
            $over = is_array($overrides[$id] ?? null) ? $overrides[$id] : [];
            $subject = trim((string) ($over['subject'] ?? ''));
            if ($subject === '') {
                $subject = $merged['subject'];
            }
            $body = (string) ($over['body'] ?? '');
            if (trim(GrossanlassMailMergeService::htmlToPlainForMatch($body)) === '') {
                $body = $merged['body'];
            }
            $this->merge->assertInquiryMailPositions($department, $inquiry, $body);
            $pdfItems = $this->pdfItemsFromOverride($department, $inquiry, $body, $over);
            $labelIds = $this->ensureLabelIds(
                $account,
                $token,
                $this->merge->gmailLabelNames($department, $inquiry),
            );
            $draft = $this->createDraftWithLabels(
                $account,
                $inquiry->getEmail(),
                $subject,
                $body,
                $inquiry->getId(),
                $this->usesFolders($account) ? $labelIds : [],
                $this->attachmentsForKind(
                    $department,
                    $inquiry,
                    DepartmentGrossanlassMailTemplate::KIND_ANFRAGE,
                    $pdfItems,
                ),
            );
            $inquiry->setGmailDraftId($draft['draftId'] !== '' ? $draft['draftId'] : $inquiry->getGmailDraftId());
            $inquiry->setMailboxUserId($user->getId());
            $inquiry->setGmailThreadId($draft['threadId'] !== '' ? $draft['threadId'] : $inquiry->getGmailThreadId());
            $inquiry->setGmailMessageId($draft['messageId'] !== '' ? $draft['messageId'] : $inquiry->getGmailMessageId());
            if ($inquiry->getStatus() === DepartmentGrossanlassInquiry::STATUS_VORSCHLAG) {
                $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ENTWURF);
            }
            $inquiry->appendThread([
                'who' => 'ok',
                'kind' => 'mail',
                'subject' => $subject,
                'text' => mb_substr($body, 0, 12000),
            ]);
            $inquiry->appendThread([
                'who' => 'ok',
                'text' => $this->mailbox($account)->label() . '-Entwurf angelegt.',
            ]);
            $updated[] = $inquiry;
        }
        if ($updated === [] && $skipped !== []) {
            throw new \InvalidArgumentException(
                'E-Mail oder Kategorie fehlt für ' . implode(', ', $skipped),
            );
        }
        $this->entityManager->flush();

        return array_map(fn (DepartmentGrossanlassInquiry $row) => $this->serializeInquiry($row), $updated);
    }

    /**
     * Gesendeter Text, Firmenantwort, kurze Verlaufsnotizen.
     *
     * @return array{
     *     sent: list<array{who: string, text: string, at: string, from: string, subject: string}>,
     *     replies: list<array{who: string, text: string, at: string, from: string, subject: string}>,
     *     history: list<array{text: string, at: string}>,
     *     gmail_open_url: string|null
     * }
     */
    public function conversation(Department $department, User $user, string $inquiryId): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canSeeCompanyContacts($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für das Postfach');
        }
        $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($inquiryId);
        if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Anfrage nicht gefunden');
        }

        $sent = [];
        $replies = [];
        $account = $this->findAccount($department, $user, $inquiry);
        $threadId = $inquiry->getGmailThreadId();
        if ($account instanceof DepartmentGrossanlassGmailAccount && $threadId) {
            try {
                foreach ($this->mailbox($account)->listThread($account, $threadId) as $message) {
                    if ($message->isDraft) {
                        continue;
                    }
                    $from = $message->from;
                    $text = trim($message->body);
                    if ($text === '') {
                        $text = trim($message->snippet);
                    }
                    if ($text === '') {
                        continue;
                    }
                    $row = $this->conversationLine(
                        ($message->isSent || GrossanlassGmailInbound::isFromAddress($from, $account->getEmail()))
                            ? 'ok'
                            : 'firm',
                        $text,
                        $this->internalDateToAtom($message->internalDate),
                        $message->subject,
                        GrossanlassGmailInbound::parseFrom($from)['email'],
                    );
                    if ($row['who'] === 'ok') {
                        $sent[] = $row;
                    } else {
                        $replies[] = $row;
                    }
                }
            } catch (\Throwable) {
            }
        }

        $history = [];
        $gmailFilledSent = $sent !== [];
        $gmailFilledReplies = $replies !== [];
        foreach ($inquiry->getThread() as $line) {
            if (!is_array($line)) {
                continue;
            }
            $who = (string) ($line['who'] ?? 'ok');
            $kind = (string) ($line['kind'] ?? '');
            $text = trim((string) ($line['text'] ?? ''));
            $at = (string) ($line['at'] ?? '');
            $subject = (string) ($line['subject'] ?? '');
            $from = (string) ($line['from'] ?? '');
            if ($kind === 'mail') {
                if (!$gmailFilledSent && $text !== '') {
                    $sent[] = $this->conversationLine('ok', $text, $at, $subject, $from);
                }
                continue;
            }
            if ($who === 'firm') {
                if (!$gmailFilledReplies && $text !== '') {
                    $replies[] = $this->conversationLine('firm', $text, $at, $subject, $from);
                }
                continue;
            }
            if ($text !== '') {
                $history[] = ['text' => $text, 'at' => $at];
            }
        }

        return [
            'sent' => $sent,
            'replies' => $replies,
            'history' => $history,
            'gmail_open_url' => $this->openUrl($department, $inquiry),
        ];
    }

    /**
     * @return array{who: string, text: string, at: string, from: string, subject: string}
     */
    private function conversationLine(string $who, string $text, string $at, string $subject, string $from): array
    {
        return [
            'who' => $who,
            'text' => $text,
            'at' => $at,
            'from' => $from,
            'subject' => $subject,
        ];
    }

    /**
     * @return array{updated: list<array<string, mixed>>, unmatched: list<array<string, mixed>>, ignored: int}
     */
    public function syncInbox(Department $department, User $user): array
    {
        $this->assertMailbox($department, $user);
        $account = $this->requireAccount($department, $user);
        $mailbox = $this->mailbox($account);
        $token = $mailbox->accessToken($account);
        $this->entityManager->flush();
        if ($this->usesFolders($account)) {
            $this->refreshGmailLabelMap($account, $token);
            $this->entityManager->flush();
        }
        $root = GrossanlassGmailRouting::resolveRoot(
            $this->merge->getGmailRouting($department),
            $department->getName(),
        );

        $inquiries = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->findBy(['departmentId' => $department->getId()]);
        $changed = [];
        $ignored = 0;
        $seen = $this->knownMessageIds($department, $inquiries);
        $sentThreads = [];
        $sentMessageIds = [];
        try {
            foreach ($mailbox->listRecentSent($account, 21, 80) as $ref) {
                $sentMessageIds[$ref['id']] = true;
                if ($ref['threadId'] !== '') {
                    $sentThreads[$ref['threadId']] = true;
                }
            }
        } catch (\Throwable) {
        }

        foreach ($inquiries as $inquiry) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            $did = false;
            $messages = [];
            if ($inquiry->getGmailThreadId()) {
                try {
                    $messages = array_map(
                        static fn (MailboxMessage $row): array => $row->toArray(),
                        $mailbox->listThread($account, (string) $inquiry->getGmailThreadId()),
                    );
                } catch (\Throwable) {
                    $messages = [];
                }
            }
            $draftThere = false;
            if ($inquiry->getGmailDraftId()) {
                $draftThere = !$mailbox->isDraftGone($account, (string) $inquiry->getGmailDraftId());
                if (!$draftThere) {
                    $inquiry->setGmailDraftId(null);
                    $did = true;
                }
            }
            if ($this->applyMailboxStatus(
                $department,
                $account,
                $token,
                $inquiry,
                $messages,
                $draftThere,
                $sentThreads,
                $sentMessageIds,
            )) {
                $did = true;
            }
            foreach ($messages as $message) {
                $result = $this->ingestMessage($department, $account, $token, $message, $inquiry, $seen, $user, $root);
                if ($result === 'ignored') {
                    ++$ignored;
                } elseif ($result === 'attached') {
                    $did = true;
                }
            }
            if ($did) {
                $changed[$inquiry->getId()] = $inquiry;
            }
        }

        try {
            $inboxIds = $mailbox->listInboxIds($account, $this->usesFolders($account) ? $root : '', 40);
        } catch (\Throwable) {
            $inboxIds = [];
        }
        foreach ($inboxIds as $messageId) {
            if (isset($seen[$messageId])) {
                continue;
            }
            try {
                $message = $mailbox->getMessage($account, $messageId)->toArray();
            } catch (\Throwable) {
                continue;
            }
            $matched = $this->resolveInquiry($department, $inquiries, $message);
            $result = $this->ingestMessage($department, $account, $token, $message, $matched, $seen, $user, $root);
            if ($result === 'ignored') {
                ++$ignored;
            } elseif ($result === 'attached' && $matched instanceof DepartmentGrossanlassInquiry) {
                $changed[$matched->getId()] = $matched;
            }
        }

        $this->entityManager->flush();

        return [
            'updated' => array_values(array_map(
                fn (DepartmentGrossanlassInquiry $row) => $this->serializeInquiry($row),
                $changed,
            )),
            'unmatched' => $this->listUnmatched($department, $user),
            'ignored' => $ignored,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listUnmatched(Department $department, User $user): array
    {
        $this->assertMailbox($department, $user);
        $rows = $this->entityManager->getRepository(DepartmentGrossanlassGmailUnmatched::class)
            ->findBy(['departmentId' => $department->getId(), 'discardedAt' => null], ['receivedAt' => 'DESC']);

        return array_map(fn (DepartmentGrossanlassGmailUnmatched $row) => $this->serializeUnmatched($row), $rows);
    }

    /**
     * @return array{inquiry: array<string, mixed>, unmatched: list<array<string, mixed>>}
     */
    public function assignUnmatched(Department $department, User $user, string $unmatchedId, string $inquiryId): array
    {
        $this->assertMailbox($department, $user);
        $row = $this->findUnmatched($department, $unmatchedId);
        $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($inquiryId);
        if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Anfrage nicht gefunden');
        }
        $account = $this->requireAccount($department, $user);
        $token = $this->gmail->accessToken($account);
        $this->entityManager->flush();
        $message = [
            'id' => $row->getGmailMessageId(),
            'threadId' => $row->getGmailThreadId(),
            'from' => $row->getFromName() !== ''
                ? $row->getFromName() . ' <' . $row->getFromEmail() . '>'
                : $row->getFromEmail(),
            'subject' => $row->getSubject(),
            'body' => $row->getBody(),
            'internalDate' => (string) ($row->getReceivedAt()->getTimestamp() * 1000),
            'headers' => [],
            'snippet' => mb_substr($row->getBody(), 0, 140),
            'messageIdHeader' => '',
        ];
        $seen = [];
        $this->attachFirmMessage($department, $account, $token, $inquiry, $message, $seen);
        $this->entityManager->remove($row);
        $this->entityManager->flush();

        return [
            'inquiry' => $this->serializeInquiry($inquiry),
            'unmatched' => $this->listUnmatched($department, $user),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function discardUnmatched(Department $department, User $user, string $unmatchedId): array
    {
        $this->assertMailbox($department, $user);
        $row = $this->findUnmatched($department, $unmatchedId);
        $row->setDiscardedAt(new \DateTime());
        $this->entityManager->flush();

        return $this->listUnmatched($department, $user);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{inquiry: array<string, mixed>, unmatched: list<array<string, mixed>>}
     */
    public function unmatchedToInquiry(Department $department, User $user, string $unmatchedId, array $data): array
    {
        $this->assertTakeInquiry($department, $user);
        $row = $this->findUnmatched($department, $unmatchedId);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            $name = $row->getFromName() !== '' ? $row->getFromName() : $row->getFromEmail();
        }
        if ($name === '') {
            throw new \InvalidArgumentException('Name ist erforderlich');
        }
        $email = strtolower(trim((string) ($data['email'] ?? $row->getFromEmail())));
        $inquiry = new DepartmentGrossanlassInquiry();
        $inquiry->setDepartment($department);
        $inquiry->setName($name);
        $inquiry->setEmail($email);
        $inquiry->setPlace(trim((string) ($data['place'] ?? '')));
        $this->applyPlaceCoords($inquiry);
        $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ANTWORT);
        $this->entityManager->persist($inquiry);
        $this->entityManager->flush();

        return $this->assignUnmatched($department, $user, $unmatchedId, $inquiry->getId());
    }

    /**
     * @return array<string, mixed>
     */
    public function createReplyDraft(Department $department, User $user, string $inquiryId, string $kind): array
    {
        if (!in_array($kind, self::REPLY_KINDS, true)) {
            throw new \InvalidArgumentException('Unbekannte Antwort-Vorlage');
        }
        if (in_array($kind, self::TAKE_REPLY_KINDS, true)) {
            $this->assertTakeInquiry($department, $user);
        } else {
            $this->assertMailbox($department, $user);
        }
        $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($inquiryId);
        if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Anfrage nicht gefunden');
        }
        if ($inquiry->getEmail() === '') {
            throw new \InvalidArgumentException('E-Mail fehlt für ' . $inquiry->getName());
        }
        $account = $this->requireAccount($department, $user, $inquiry);
        $token = $this->gmail->accessToken($account);
        $this->entityManager->flush();
        $this->applyStatusForReplyKind($department, $user, $inquiry, $kind);
        $merged = $this->merge->preview($department, $inquiry, $kind);
        $attachments = $this->attachmentsForKind($department, $inquiry, $kind);
        if ($kind === DepartmentGrossanlassMailTemplate::KIND_PRAEZISIEREN) {
            $this->procurement->freezeAskedFromInquiry($department, $inquiry);
        }
        $labelIds = $this->usesFolders($account)
            ? $this->ensureLabelIds($account, $token, $this->merge->gmailLabelNames($department, $inquiry))
            : [];
        $inReplyTo = null;
        if ($inquiry->getGmailThreadId()) {
            try {
                $thread = $this->mailbox($account)->listThread($account, (string) $inquiry->getGmailThreadId());
                for ($i = count($thread) - 1; $i >= 0; --$i) {
                    if ($thread[$i]->messageIdHeader !== '') {
                        $inReplyTo = $thread[$i]->messageIdHeader;
                        break;
                    }
                }
            } catch (\Throwable) {
                $inReplyTo = null;
            }
        }
        $draft = $this->mailbox($account)->createDraft(
            $account,
            $inquiry->getEmail(),
            $merged['subject'],
            $merged['body'],
            $inquiry->getId(),
            $labelIds,
            $inquiry->getGmailThreadId(),
            $inReplyTo,
            $attachments,
        );
        $inquiry->setGmailDraftId($draft['draftId'] !== '' ? $draft['draftId'] : $inquiry->getGmailDraftId());
        if ($draft['threadId'] !== '') {
            $inquiry->setGmailThreadId($draft['threadId']);
        }
        if ($inquiry->getGmailThreadId()) {
            $this->applyInquiryStatusLabels($department, $account, $token, $inquiry, $inquiry->getGmailThreadId());
        }
        $inquiry->appendThread([
            'who' => 'ok',
            'kind' => 'mail',
            'subject' => (string) ($merged['subject'] ?? ''),
            'text' => mb_substr((string) ($merged['body'] ?? ''), 0, 12000),
        ]);
        $inquiry->appendThread([
            'who' => 'ok',
            'text' => 'Antwort-Entwurf im Postfach: ' . $kind,
        ]);
        $this->entityManager->flush();

        return $this->serializeInquiry($inquiry);
    }

    public function requireAccount(Department $department, User $user, ?DepartmentGrossanlassInquiry $inquiry = null): DepartmentGrossanlassGmailAccount
    {
        $account = $this->findAccount($department, $user, $inquiry);
        if (!$account instanceof DepartmentGrossanlassGmailAccount) {
            throw new \RuntimeException('Postfach ist nicht verbunden');
        }

        return $account;
    }

    /**
     * @param list<DepartmentGrossanlassInquiry> $inquiries
     * @param array<string, true> $seen
     * @param array<string, mixed> $message
     * @param string $root
     */
    private function ingestMessage(
        Department $department,
        DepartmentGrossanlassGmailAccount $account,
        string $token,
        array $message,
        ?DepartmentGrossanlassInquiry $inquiry,
        array &$seen,
        User $user,
        string $root,
    ): string {
        unset($user);
        $id = (string) ($message['id'] ?? '');
        if ($id === '' || isset($seen[$id])) {
            return 'skip';
        }
        $labels = [];
        foreach ($message['labelIds'] ?? [] as $label) {
            $labels[] = strtoupper((string) $label);
        }
        if (in_array('DRAFT', $labels, true)) {
            $seen[$id] = true;

            return 'skip';
        }
        $from = (string) ($message['from'] ?? '');
        $subject = (string) ($message['subject'] ?? '');
        $headers = is_array($message['headers'] ?? null) ? $message['headers'] : [];
        if (GrossanlassGmailInbound::isFromAddress($from, $account->getEmail())) {
            $seen[$id] = true;

            return 'skip';
        }
        if (GrossanlassGmailInbound::isIgnorable($headers, $from, $subject)) {
            $seen[$id] = true;

            return 'ignored';
        }
        if ($inquiry instanceof DepartmentGrossanlassInquiry) {
            $this->attachFirmMessage($department, $account, $token, $inquiry, $message, $seen);

            return 'attached';
        }
        if ($this->usesFolders($account) && !$this->messageHasRootLabel($account, $message, $root)) {
            $seen[$id] = true;

            return 'skip';
        }
        $this->storeUnmatched($department, $message);
        $seen[$id] = true;

        return 'unmatched';
    }

    /**
     * @param list<DepartmentGrossanlassInquiry> $inquiries
     * @param array<string, mixed> $message
     */
    private function resolveInquiry(Department $department, array $inquiries, array $message): ?DepartmentGrossanlassInquiry
    {
        $threadId = (string) ($message['threadId'] ?? '');
        if ($threadId !== '') {
            foreach ($inquiries as $inquiry) {
                if ($inquiry->getGmailThreadId() === $threadId) {
                    return $inquiry;
                }
            }
        }
        $headers = is_array($message['headers'] ?? null) ? $message['headers'] : [];
        $headerId = strtolower(trim((string) ($headers['x-ematchef-anfrage'] ?? '')));
        $ids = GrossanlassGmailInbound::findInquiryIds(
            $headerId,
            (string) ($message['subject'] ?? ''),
            (string) ($message['body'] ?? ''),
            (string) ($message['snippet'] ?? ''),
        );
        if ($headerId !== '' && !in_array($headerId, $ids, true) && IdGenerator::isValid($headerId) && str_starts_with($headerId, IdRegistry::prefixFor(DepartmentGrossanlassInquiry::class))) {
            array_unshift($ids, $headerId);
        }
        foreach ($ids as $inquiryId) {
            foreach ($inquiries as $inquiry) {
                if (strtolower($inquiry->getId()) === $inquiryId) {
                    return $inquiry;
                }
            }
        }
        $fromEmail = GrossanlassGmailInbound::parseFrom((string) ($message['from'] ?? ''))['email'];
        if ($fromEmail === '') {
            return null;
        }
        $hits = [];
        foreach ($inquiries as $inquiry) {
            if (strtolower($inquiry->getEmail()) === $fromEmail) {
                $hits[] = $inquiry;
            }
        }
        if (count($hits) === 1) {
            return $hits[0];
        }
        unset($department);

        return null;
    }

    /**
     * @param array<string, mixed> $message
     * @param array<string, true> $seen
     */
    private function attachFirmMessage(
        Department $department,
        DepartmentGrossanlassGmailAccount $account,
        string $token,
        DepartmentGrossanlassInquiry $inquiry,
        array $message,
        array &$seen,
    ): void {
        $id = (string) ($message['id'] ?? '');
        if ($id !== '') {
            $seen[$id] = true;
        }
        foreach ($inquiry->getThread() as $line) {
            if (($line['gmail_message_id'] ?? '') === $id && $id !== '') {
                return;
            }
        }
        $threadId = (string) ($message['threadId'] ?? '');
        if ($threadId !== '' && !$inquiry->getGmailThreadId()) {
            $inquiry->setGmailThreadId($threadId);
        }
        $at = $this->internalDateToAtom((string) ($message['internalDate'] ?? ''));
        $from = GrossanlassGmailInbound::parseFrom((string) ($message['from'] ?? ''));
        $text = trim((string) ($message['body'] ?? ''));
        if ($text === '') {
            $text = trim((string) ($message['snippet'] ?? ''));
        }
        $inquiry->appendThread([
            'who' => 'firm',
            'text' => $text !== '' ? $text : '(kein Text)',
            'at' => $at,
            'from' => $from['email'],
            'subject' => (string) ($message['subject'] ?? ''),
            'gmail_message_id' => $id,
        ]);
        if (in_array($inquiry->getStatus(), [
            DepartmentGrossanlassInquiry::STATUS_GESENDET,
            DepartmentGrossanlassInquiry::STATUS_ENTWURF,
            DepartmentGrossanlassInquiry::STATUS_VORSCHLAG,
        ], true)) {
            $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ANTWORT);
        }
        if ($threadId !== '') {
            $this->applyInquiryStatusLabels($department, $account, $token, $inquiry, $threadId);
        }
    }

    /**
     * @param array<string, mixed> $message
     */
    private function storeUnmatched(Department $department, array $message): void
    {
        $id = (string) ($message['id'] ?? '');
        if ($id === '') {
            return;
        }
        $existing = $this->entityManager->getRepository(DepartmentGrossanlassGmailUnmatched::class)
            ->findOneBy(['departmentId' => $department->getId(), 'gmailMessageId' => $id]);
        if ($existing instanceof DepartmentGrossanlassGmailUnmatched) {
            return;
        }
        $from = GrossanlassGmailInbound::parseFrom((string) ($message['from'] ?? ''));
        $row = new DepartmentGrossanlassGmailUnmatched();
        $row->setDepartment($department);
        $row->setGmailMessageId($id);
        $row->setGmailThreadId((string) ($message['threadId'] ?? ''));
        $row->setFromEmail($from['email']);
        $row->setFromName($from['name']);
        $row->setSubject(mb_substr((string) ($message['subject'] ?? ''), 0, 255));
        $body = trim((string) ($message['body'] ?? ''));
        if ($body === '') {
            $body = (string) ($message['snippet'] ?? '');
        }
        $row->setBody($body);
        $row->setReceivedAt(new \DateTime($this->internalDateToAtom((string) ($message['internalDate'] ?? ''))));
        $this->entityManager->persist($row);
    }

    /**
     * @param list<object> $inquiries
     * @return array<string, true>
     */
    private function knownMessageIds(Department $department, array $inquiries): array
    {
        $seen = [];
        foreach ($inquiries as $inquiry) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            if ($inquiry->getGmailMessageId()) {
                $seen[$inquiry->getGmailMessageId()] = true;
            }
            foreach ($inquiry->getThread() as $line) {
                $mid = (string) ($line['gmail_message_id'] ?? '');
                if ($mid !== '') {
                    $seen[$mid] = true;
                }
            }
        }
        $unmatched = $this->entityManager->getRepository(DepartmentGrossanlassGmailUnmatched::class)
            ->findBy(['departmentId' => $department->getId()]);
        foreach ($unmatched as $row) {
            if ($row instanceof DepartmentGrossanlassGmailUnmatched) {
                $seen[$row->getGmailMessageId()] = true;
            }
        }

        return $seen;
    }

    /**
     * @param list<array<string, mixed>> $messages
     * @param array<string, true> $sentThreads
     * @param array<string, true> $sentMessageIds
     */
    private function applyMailboxStatus(
        Department $department,
        DepartmentGrossanlassGmailAccount $account,
        string $token,
        DepartmentGrossanlassInquiry $inquiry,
        array $messages,
        bool $draftThere,
        array $sentThreads = [],
        array $sentMessageIds = [],
    ): bool {
        $flags = GrossanlassGmailInbound::mailboxFlags($messages, $account->getEmail(), $draftThere);
        $threadId = $inquiry->getGmailThreadId();
        if ($threadId && isset($sentThreads[$threadId])) {
            $flags['has_sent'] = true;
        }
        $messageId = $inquiry->getGmailMessageId();
        if ($messageId && isset($sentMessageIds[$messageId])) {
            $flags['has_sent'] = true;
        }
        $next = GrossanlassGmailInbound::statusFromMailbox(
            $inquiry->getStatus(),
            $flags['has_firm_reply'],
            $flags['has_sent'],
            $flags['has_draft'],
        );
        if ($next === null) {
            return false;
        }
        $inquiry->setStatus($next);
        if ($next === DepartmentGrossanlassInquiry::STATUS_GESENDET) {
            $inquiry->setGmailDraftId(null);
            if ($inquiry->getAskedVia() === null) {
                $inquiry->setAskedVia('mailbox');
                $inquiry->setAskedAt(new \DateTime());
            }
        }
        $note = match ($next) {
            DepartmentGrossanlassInquiry::STATUS_GESENDET => 'Im Postfach als gesendet erkannt.',
            DepartmentGrossanlassInquiry::STATUS_ANTWORT => 'Firmenantwort im Postfach erkannt.',
            DepartmentGrossanlassInquiry::STATUS_ENTWURF => 'Im Postfach liegt noch ein Entwurf (nicht gesendet).',
            default => 'Status aus dem Postfach übernommen.',
        };
        $inquiry->appendThread(['who' => 'ok', 'text' => $note]);
        $threadId = $inquiry->getGmailThreadId();
        if ($threadId) {
            $this->applyInquiryStatusLabels($department, $account, $token, $inquiry, $threadId);
        }

        return true;
    }

    private function applyInquiryStatusLabels(
        Department $department,
        DepartmentGrossanlassGmailAccount $account,
        string $token,
        DepartmentGrossanlassInquiry $inquiry,
        string $threadId,
    ): void {
        if (!$this->usesFolders($account)) {
            return;
        }
        $routing = $this->merge->getGmailRouting($department);
        $current = GrossanlassGmailRouting::inquiryStatusPath(
            $routing,
            $department->getName(),
            $inquiry->getStatus(),
        );
        $all = GrossanlassGmailRouting::allStatusLabelNames($routing, $department->getName());
        $addNames = $current !== '' ? [$current] : [];
        $removeNames = [];
        foreach ($all as $name) {
            if ($name === $current || ($current !== '' && str_starts_with($current, $name . '/'))) {
                continue;
            }
            $removeNames[] = $name;
        }
        $add = $this->ensureLabelIds($account, $token, $addNames);
        $remove = [];
        $map = $account->getLabelMap();
        foreach ($removeNames as $name) {
            if (isset($map[$name]) && $name !== $current) {
                $remove[] = $map[$name];
            }
        }
        try {
            $this->gmail->modifyThreadLabels($token, $threadId, $add, $remove);
        } catch (\Throwable) {
        }
    }

    /**
     * @param list<string> $wanted
     */
    private function renameSingleOrphan(
        DepartmentGrossanlassGmailAccount $account,
        string $token,
        array $wanted,
    ): int {
        $map = $account->getLabelMap();
        $wantedSet = array_fill_keys($wanted, true);
        $gmailNames = array_fill_keys(array_keys($map), true);
        $missing = [];
        foreach ($wanted as $name) {
            if ($name !== '' && !isset($gmailNames[$name])) {
                $missing[] = $name;
            }
        }
        $orphans = [];
        foreach ($map as $oldName => $id) {
            if ($oldName !== '' && !isset($wantedSet[$oldName])) {
                $orphans[] = ['name' => $oldName, 'id' => (string) $id];
            }
        }
        if (count($missing) !== 1 || count($orphans) !== 1) {
            return 0;
        }
        $from = $orphans[0];
        $to = $missing[0];
        try {
            $this->gmail->renameLabel($token, $from['id'], $to);
        } catch (\Throwable) {
            return 0;
        }
        unset($map[$from['name']]);
        $map[$to] = $from['id'];
        $account->setLabelMap($map);

        return 1;
    }

    /**
     * @return list<string>
     */
    private function configuredLabelNames(Department $department, User $user): array
    {
        $packages = $this->merge->allCategoryNames($department);
        $inquiries = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->findBy(['departmentId' => $department->getId()]);
        foreach ($inquiries as $inquiry) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            foreach ($this->merge->resolvePackageLabels($department, $inquiry->getCategoryIds()) as $name) {
                $packages[] = $name;
            }
        }
        $packages = array_values(array_unique($packages));
        $routing = $this->merge->getGmailRouting($department);
        $names = array_merge(
            GrossanlassGmailRouting::labelNames($routing, $department->getName(), $packages, GrossanlassGmailRouting::STATUS_WAITING),
            GrossanlassGmailRouting::allStatusLabelNames($routing, $department->getName()),
        );
        $names = array_values(array_unique(array_filter($names, static fn (string $name) => $name !== '')));
        usort($names, static fn (string $a, string $b) => substr_count($a, '/') <=> substr_count($b, '/'));

        return $names;
    }

    /**
     * @return list<array{name: string, exists: bool, gmail_id: string|null}>
     */
    private function labelRows(
        Department $department,
        User $user,
        DepartmentGrossanlassGmailAccount $account,
    ): array {
        $map = $account->getLabelMap();
        $rows = [];
        foreach ($this->configuredLabelNames($department, $user) as $name) {
            $id = $map[$name] ?? null;
            $rows[] = [
                'name' => $name,
                'exists' => is_string($id) && $id !== '',
                'gmail_id' => is_string($id) && $id !== '' ? $id : null,
            ];
        }

        return $rows;
    }

    /**
     * @return array{
     *     labels: list<array{name: string, exists: bool, gmail_id: string|null}>,
     *     gmail_labels: list<string>,
     *     suggested_root: string,
     *     gmail_routing: array<string, mixed>,
     *     unused_gmail_labels: list<string>
     * }
     */
    private function labelPayload(
        Department $department,
        User $user,
        DepartmentGrossanlassGmailAccount $account,
    ): array {
        $gmailLabels = array_keys($account->getLabelMap());
        natcasesort($gmailLabels);
        $wanted = $this->configuredLabelNames($department, $user);
        $routing = $this->merge->getGmailRouting($department);

        return [
            'labels' => $this->labelRows($department, $user, $account),
            'gmail_labels' => array_values($gmailLabels),
            'suggested_root' => GrossanlassGmailRouting::suggestRoot($gmailLabels, $department->getName()),
            'gmail_routing' => $routing,
            'unused_gmail_labels' => GrossanlassGmailRouting::unusedGmailLabels(
                array_values($gmailLabels),
                $wanted,
                GrossanlassGmailRouting::resolveRoot($routing, $department->getName()),
            ),
        ];
    }

    private function refreshGmailLabelMap(DepartmentGrossanlassGmailAccount $account, string $token): void
    {
        $map = $account->getLabelMap();
        foreach ($this->gmail->listLabels($token) as $label) {
            $map[$label['name']] = $label['id'];
        }
        $account->setLabelMap($map);
    }

    /**
     * @param array<string, mixed> $over
     * @return list<string>
     */
    private function pdfItemsFromOverride(
        Department $department,
        DepartmentGrossanlassInquiry $inquiry,
        string $body,
        array $over,
    ): array {
        $catalog = $this->merge->bodyPositionCatalog($department, $inquiry);
        $match = GrossanlassMailMergeService::matchBodyPositions($body, $catalog['allowed'], $catalog['other']);
        $override = array_key_exists('pdf_items', $over) && is_array($over['pdf_items'])
            ? $over['pdf_items']
            : null;

        return GrossanlassMailMergeService::resolveAttachmentItemLabels(
            $catalog['allowed'],
            $match['omitted'],
            $override,
        );
    }

    /**
     * @param list<string>|null $pdfItemLabels null = alle Bedarfspositionen
     * @return list<array{filename: string, mime: string, content: string}>
     */
    private function attachmentsForKind(
        Department $department,
        DepartmentGrossanlassInquiry $inquiry,
        string $kind,
        ?array $pdfItemLabels = null,
    ): array {
        if (!GrossanlassMailMergeService::kindAttachesFiles($kind)) {
            return [];
        }
        $out = $this->mailAttachments->gmailPayloads($department);
        $pdf = $this->materialPdf->attachmentFor($department, $inquiry, $pdfItemLabels);
        if ($pdf !== null) {
            $out[] = $pdf;
        }

        return $out;
    }

    /**
     * @param list<string> $labelIds
     * @param list<array{filename: string, mime: string, content: string}> $attachments
     * @return array{draftId: string, threadId: string, messageId: string}
     */
    private function createDraftWithLabels(
        DepartmentGrossanlassGmailAccount $account,
        string $to,
        string $subject,
        string $body,
        string $inquiryId,
        array $labelIds,
        array $attachments = [],
    ): array {
        return $this->mailbox($account)->createDraft(
            $account,
            $to,
            $subject,
            $body,
            $inquiryId,
            $labelIds,
            null,
            null,
            $attachments,
        );
    }

    /**
     * @param list<string> $names
     */
    private function deletePackageLabels(
        DepartmentGrossanlassGmailAccount $account,
        string $token,
        array $names,
    ): void {
        $map = $account->getLabelMap();
        $unique = array_values(array_unique(array_filter($names, static fn (string $name) => $name !== '')));
        usort($unique, static fn (string $a, string $b) => substr_count($b, '/') <=> substr_count($a, '/'));
        foreach ($unique as $name) {
            $id = $map[$name] ?? null;
            if (!is_string($id) || $id === '') {
                continue;
            }
            try {
                $this->gmail->deleteLabel($token, $id);
            } catch (\Throwable) {
                continue;
            }
            unset($map[$name]);
        }
        $account->setLabelMap($map);
    }

    /**
     * @param list<string> $names
     * @return list<string>
     */
    private function ensureLabelIds(
        DepartmentGrossanlassGmailAccount $account,
        string $token,
        array $names,
    ): array {
        $map = $account->getLabelMap();
        if ($map === []) {
            foreach ($this->gmail->listLabels($token) as $label) {
                $map[$label['name']] = $label['id'];
            }
        }
        $ids = [];
        foreach ($names as $name) {
            if ($name === '') {
                continue;
            }
            if (!isset($map[$name])) {
                try {
                    $map[$name] = $this->gmail->createLabel($token, $name);
                } catch (\Throwable) {
                    continue;
                }
            }
            $ids[] = $map[$name];
        }
        $account->setLabelMap($map);

        return array_values(array_unique($ids));
    }

    private function applyStatusForReplyKind(
        Department $department,
        User $user,
        DepartmentGrossanlassInquiry $inquiry,
        string $kind,
    ): void {
        if ($kind === DepartmentGrossanlassMailTemplate::KIND_ZUSAGE_OK
            || $kind === DepartmentGrossanlassMailTemplate::KIND_NEHMEN
        ) {
            // Die Zusage setzt den Status selbst; scheitert sie (keine Bedarfsposition), bleibt die Anfrage unverändert.
            $this->commitments->ensureFromInquiry($department, $user, $inquiry->getId());
            $this->procurement->freezeAskedFromInquiry($department, $inquiry);

            return;
        }
        if ($kind === DepartmentGrossanlassMailTemplate::KIND_DANK_ABSAGE
            || $kind === DepartmentGrossanlassMailTemplate::KIND_NICHT_GENOMMEN
        ) {
            $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ABSAGE);
        }
    }

    private function findUnmatched(Department $department, string $id): DepartmentGrossanlassGmailUnmatched
    {
        $row = $this->entityManager->getRepository(DepartmentGrossanlassGmailUnmatched::class)->find($id);
        if (!$row instanceof DepartmentGrossanlassGmailUnmatched
            || $row->getDepartmentId() !== $department->getId()
            || $row->getDiscardedAt() !== null
        ) {
            throw new \InvalidArgumentException('Nachricht nicht gefunden');
        }

        return $row;
    }

    /** Das Postfach der Anfrage (wer den Entwurf angelegt hat), sonst das eigene der handelnden Person. */
    private function findAccount(Department $department, ?User $user, ?DepartmentGrossanlassInquiry $inquiry = null): ?DepartmentGrossanlassGmailAccount
    {
        $ownerId = $inquiry?->getMailboxUserId() ?? $user?->getId();
        if ($ownerId === null) {
            return null;
        }
        $account = $this->entityManager->getRepository(DepartmentGrossanlassGmailAccount::class)
            ->find(['departmentId' => $department->getId(), 'userId' => $ownerId]);

        return $account instanceof DepartmentGrossanlassGmailAccount ? $account : null;
    }

    private function applyPlaceCoords(DepartmentGrossanlassInquiry $inquiry): void
    {
        $coords = $this->geocoder->geocode($inquiry->getPlace());
        $inquiry->setLatitude($coords['lat'] ?? null);
        $inquiry->setLongitude($coords['lng'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeInquiry(DepartmentGrossanlassInquiry $inquiry): array
    {
        return [
            'id' => $inquiry->getId(),
            'reference' => $this->merge->displayReference($inquiry->getDepartment(), $inquiry->getId()),
            'name' => $inquiry->getName(),
            'email' => $inquiry->getEmail(),
            'place' => $inquiry->getPlace(),
            'latitude' => $inquiry->getLatitude(),
            'longitude' => $inquiry->getLongitude(),
            'website' => $inquiry->getWebsite(),
            'offering' => $inquiry->getOffering(),
            'notes' => $inquiry->getNotes(),
            ...$inquiry->serializeContact(),
            'phone' => $inquiry->getPhone(),
            'category_ids' => $inquiry->getCategoryIds(),
            'status' => $inquiry->getStatus(),
            'tip_from' => $inquiry->getTipFrom(),
            'tip_wish_id' => $inquiry->getTipWishId(),
            'tip_submitted_by' => $inquiry->serializeTipSubmitter(),
            'thread' => $inquiry->getThread(),
            'gmail_draft_id' => $inquiry->getGmailDraftId(),
            'gmail_thread_id' => $inquiry->getGmailThreadId(),
            'gmail_open_url' => $this->openUrl($inquiry->getDepartment(), $inquiry),
            'gmail_message_id' => $inquiry->getGmailMessageId(),
            'created_at' => $inquiry->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $inquiry->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeUnmatched(DepartmentGrossanlassGmailUnmatched $row): array
    {
        return [
            'id' => $row->getId(),
            'gmail_message_id' => $row->getGmailMessageId(),
            'gmail_thread_id' => $row->getGmailThreadId(),
            'from_email' => $row->getFromEmail(),
            'from_name' => $row->getFromName(),
            'subject' => $row->getSubject(),
            'body' => $row->getBody(),
            'received_at' => $row->getReceivedAt()->format(\DateTimeInterface::ATOM),
            'gmail_open_url' => $this->openUrlForDepartment(
                $row->getDepartment(),
                $row->getGmailThreadId(),
                $row->getGmailMessageId(),
            ),
        ];
    }

    private function openUrl(Department $department, DepartmentGrossanlassInquiry $inquiry): ?string
    {
        return $this->openUrlForDepartment(
            $department,
            $inquiry->getGmailThreadId(),
            $inquiry->getGmailMessageId() ?: $inquiry->getGmailDraftId(),
        );
    }

    private function openUrlForDepartment(Department $department, ?string $threadId, ?string $draftId): ?string
    {
        $account = $this->entityManager->getRepository(DepartmentGrossanlassGmailAccount::class)
            ->findOneBy(['departmentId' => $department->getId()]);
        $providerId = $account instanceof DepartmentGrossanlassGmailAccount ? $account->getProvider() : 'gmail';

        return $this->mailboxes->get($providerId)->openUrl($threadId, $draftId);
    }

    private function mailbox(DepartmentGrossanlassGmailAccount $account): GrossanlassMailboxProvider
    {
        return $this->mailboxes->get($account->getProvider());
    }

    private function usesFolders(DepartmentGrossanlassGmailAccount $account): bool
    {
        return $this->mailbox($account)->capabilities()['folders'] === true;
    }

    private function assertFolders(DepartmentGrossanlassGmailAccount $account): void
    {
        if (!$this->usesFolders($account)) {
            throw new \RuntimeException('Ordner gibt es nur beim Gmail-Postfach.');
        }
    }

    private function internalDateToAtom(string $internalDate): string
    {
        if ($internalDate !== '' && ctype_digit($internalDate)) {
            $seconds = intdiv((int) $internalDate, 1000);

            return (new \DateTime('@' . $seconds))->format(\DateTimeInterface::ATOM);
        }
        if ($internalDate !== '') {
            try {
                return (new \DateTime($internalDate))->format(\DateTimeInterface::ATOM);
            } catch (\Exception) {
            }
        }

        return (new \DateTime())->format(\DateTimeInterface::ATOM);
    }

    /**
     * @param array<string, mixed> $message
     */
    private function messageHasRootLabel(
        DepartmentGrossanlassGmailAccount $account,
        array $message,
        string $root,
    ): bool {
        $idToName = [];
        foreach ($account->getLabelMap() as $name => $id) {
            if (is_string($id) && $id !== '') {
                $idToName[$id] = (string) $name;
            }
        }
        $names = [];
        foreach ($message['labelIds'] ?? [] as $id) {
            $id = (string) $id;
            if (isset($idToName[$id])) {
                $names[] = $idToName[$id];
            }
        }

        return GrossanlassGmailRouting::hasRootLabel($names, $root);
    }

    public function assertCanEditMailTemplates(Department $department, User $user): void
    {
        $this->assertMailbox($department, $user);
    }

    private function assertSeeMailSettings(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canSeeMailSettings($user, $department) && !$this->access->canConnectGmail($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für die Mail-Einstellungen');
        }
    }

    private function assertMailbox(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canWorkMailbox($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für das Postfach');
        }
    }

    private function assertConnectGmail(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canConnectGmail($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung, Gmail zu verbinden');
        }
    }

    private function assertCreateMailDrafts(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canCreateMailDrafts($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Anfrage-Wellen-Entwürfe');
        }
    }

    private function assertTakeInquiry(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canTakeInquiry($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung, Anfragen zu nehmen');
        }
    }
}
