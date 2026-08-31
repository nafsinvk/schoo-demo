<?php
/**
 * The termination notice: what the parent will be told, before they are told it.
 *
 * The termination has already been applied by the time this screen is reached. Nothing
 * here changes the enrolment — the only decisions are whether to send this e-mail, and
 * in what words.
 *
 * @var array $notice, $request, $student
 */
$status   = $notice['status'];
$isSent   = $status === 'sent';
$isLocked = $isSent;   // sent is final; skipped and failed can still be reopened

$statusMeta = [
    'draft'   => ['bg-warning text-dark', 'fa-pen-to-square', 'Draft — not sent'],
    'sent'    => ['bg-success',           'fa-paper-plane',   'Sent'],
    'skipped' => ['bg-secondary',         'fa-ban',           'Not notified'],
    'failed'  => ['bg-danger',            'fa-triangle-exclamation', 'Send failed'],
];
[$badgeClass, $badgeIcon, $badgeText] = $statusMeta[$status] ?? $statusMeta['draft'];

$recipient = trim((string)($notice['recipient_email'] ?? ''));
$edited    = !empty($notice['edited_at']);
?>

<div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="fas fa-envelope-open-text me-2"></i>Termination Notice</h4>
        <div class="d-flex gap-2">
            <a href="/admin/fees/student/<?= (int)$notice['idStudent'] ?>" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-user me-1"></i>Student page
            </a>
            <a href="/admin/terminations" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-list me-1"></i>All terminations
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- What already happened, stated plainly: the termination is not pending on this page. -->
    <div class="alert <?= $isSent ? 'alert-secondary' : 'alert-info' ?> d-flex align-items-start gap-2">
        <i class="fas fa-circle-info mt-1"></i>
        <div>
            <strong><?= htmlspecialchars(trim((string)($student['name'] ?? 'This student'))); ?></strong>
            has been terminated
            <?php if (!empty($request['effective_end_date'])): ?>
                effective <strong><?= htmlspecialchars(date('j F Y', strtotime($request['effective_end_date']))); ?></strong>
            <?php endif; ?>.
            <?php if ($isSent): ?>
                The notice below was sent to the parent
                <?= !empty($notice['sent_at']) ? 'on ' . htmlspecialchars(date('j M Y, H:i', strtotime($notice['sent_at']))) : '' ?>
                <?= !empty($notice['sent_by_name']) ? 'by ' . htmlspecialchars($notice['sent_by_name']) : '' ?>.
            <?php else: ?>
                <strong>The parent has not been told.</strong> Nothing is sent until you press
                <em>Send notification</em> below.
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-4">
        <!-- Left: the editable source -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="fas fa-pen-to-square"></i>
                    <strong>Message</strong>
                    <span class="badge <?= $badgeClass ?> ms-auto">
                        <i class="fas <?= $badgeIcon ?> me-1"></i><?= $badgeText ?>
                    </span>
                </div>
                <div class="card-body">

                    <div class="mb-3">
                        <label class="form-label small text-uppercase text-muted mb-1">To</label>
                        <div class="fw-semibold">
                            <?php if ($recipient !== ''): ?>
                                <?= htmlspecialchars($recipient); ?>
                                <?php if (!empty($notice['recipient_name'])): ?>
                                    <span class="text-muted">(<?= htmlspecialchars($notice['recipient_name']); ?>)</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-danger">
                                    <i class="fas fa-triangle-exclamation me-1"></i>No e-mail address on file
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <form method="POST" action="/admin/terminations/<?= (int)$notice['termination_id'] ?>/notice/send" id="noticeForm">
                        <?= \App\Core\Csrf::field() ?>

                        <div class="mb-3">
                            <label for="noticeSubject" class="form-label fw-semibold">Subject</label>
                            <input type="text" class="form-control" id="noticeSubject" name="subject"
                                   maxlength="255" required
                                   value="<?= htmlspecialchars((string)$notice['subject']); ?>"
                                   <?= $isLocked ? 'readonly' : '' ?>>
                        </div>

                        <div class="mb-2">
                            <label class="form-label fw-semibold" id="messageLabel">Message</label>

                            <?php if (!$isLocked): ?>
                                <!-- Formatting buttons act on the editable box below.
                                     execCommand is deprecated but is the only thing every
                                     current browser still implements for this without a
                                     third-party editor, and the output is sanitised and
                                     re-styled server side anyway (App\Core\EmailHtml). -->
                                <div class="btn-toolbar border rounded-top bg-light p-1 gap-1" role="toolbar" aria-label="Formatting">
                                    <button type="button" class="btn btn-sm btn-light border" data-cmd="bold" title="Bold (Ctrl+B)"><i class="fas fa-bold"></i></button>
                                    <button type="button" class="btn btn-sm btn-light border" data-cmd="italic" title="Italic (Ctrl+I)"><i class="fas fa-italic"></i></button>
                                    <button type="button" class="btn btn-sm btn-light border" data-cmd="underline" title="Underline"><i class="fas fa-underline"></i></button>
                                    <span class="vr mx-1"></span>
                                    <button type="button" class="btn btn-sm btn-light border" data-cmd="insertUnorderedList" title="Bulleted list"><i class="fas fa-list-ul"></i></button>
                                    <button type="button" class="btn btn-sm btn-light border" data-cmd="insertOrderedList" title="Numbered list"><i class="fas fa-list-ol"></i></button>
                                    <span class="vr mx-1"></span>
                                    <button type="button" class="btn btn-sm btn-light border" id="linkBtn" title="Add link"><i class="fas fa-link"></i></button>
                                    <button type="button" class="btn btn-sm btn-light border" data-cmd="unlink" title="Remove link"><i class="fas fa-link-slash"></i></button>
                                    <span class="vr mx-1"></span>
                                    <button type="button" class="btn btn-sm btn-light border" data-cmd="undo" title="Undo"><i class="fas fa-rotate-left"></i></button>
                                </div>
                            <?php endif; ?>

                            <!-- The visible editor. Its HTML is copied into the hidden field
                                 on submit, so the form still posts an ordinary value. -->
                            <div id="messageEditor"
                                 class="form-control <?= $isLocked ? '' : 'rounded-top-0' ?>"
                                 style="min-height:280px;overflow-y:auto;background:#fff"
                                 <?= $isLocked ? '' : 'contenteditable="true"' ?>
                                 aria-labelledby="messageLabel"
                            ><?= (string)$notice['message_html']; ?></div>

                            <input type="hidden" name="message_html" id="messageHtmlField">

                            <div class="form-text">
                                Write to the parent as you would in an e-mail — the header, the amount
                                outstanding, the payment button and the footer are added automatically and
                                cannot be edited here. Your wording is saved against this termination, so
                                the record shows what the parent actually received.
                            </div>
                        </div>

                        <?php if ($edited): ?>
                            <p class="small text-muted">
                                <i class="fas fa-clock-rotate-left me-1"></i>Edited
                                <?= htmlspecialchars(date('j M Y, H:i', strtotime($notice['edited_at']))); ?>
                                <?= !empty($notice['edited_by_name']) ? 'by ' . htmlspecialchars($notice['edited_by_name']) : '' ?>.
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($notice['send_error'])): ?>
                            <div class="alert alert-danger small py-2">
                                <i class="fas fa-triangle-exclamation me-1"></i>
                                Last attempt failed: <?= htmlspecialchars($notice['send_error']); ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!$isLocked): ?>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button type="submit" class="btn btn-primary" id="sendNoticeBtn"
                                        <?= $recipient === '' ? 'disabled title="No e-mail address on file"' : '' ?>>
                                    <i class="fas fa-paper-plane me-1"></i>Send notification
                                </button>
                                <button type="submit" class="btn btn-outline-secondary"
                                        formaction="/admin/terminations/<?= (int)$notice['termination_id'] ?>/notice"
                                        formnovalidate>
                                    <i class="fas fa-floppy-disk me-1"></i>Save draft
                                </button>
                            </div>
                        <?php else: ?>
                            <p class="small text-muted mb-0">
                                <i class="fas fa-lock me-1"></i>This notice has been sent, so it can no longer
                                be edited — the record has to match what the parent received.
                            </p>
                        <?php endif; ?>
                    </form>

                    <?php if (!$isLocked): ?>
                        <hr>
                        <div class="d-flex flex-wrap gap-2">
                            <form method="POST" action="/admin/terminations/<?= (int)$notice['termination_id'] ?>/notice/reset"
                                  onsubmit="return confirm('Discard your edits and restore the standard wording?');">
                                <?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-secondary">
                                    <i class="fas fa-rotate-left me-1"></i>Reset to standard wording
                                </button>
                            </form>
                            <form method="POST" action="/admin/terminations/<?= (int)$notice['termination_id'] ?>/notice/skip"
                                  onsubmit="return confirm('Mark this termination as ‘do not notify’? No e-mail will be sent to the parent.');">
                                <?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="fas fa-ban me-1"></i>Do not notify
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>

        <!-- Right: what it will look like in the parent's inbox -->
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex align-items-center gap-2">
                    <i class="fas fa-eye"></i><strong>Preview</strong>
                    <span class="small text-muted ms-auto" id="previewState">as it will arrive</span>
                </div>
                <div class="card-body p-0">
                    <div class="px-3 py-2 border-bottom bg-light small">
                        <div><span class="text-muted">Subject:</span>
                            <strong id="previewSubject"><?= htmlspecialchars((string)$notice['subject']); ?></strong></div>
                    </div>
                    <!--
                        Rendered in a sandboxed iframe rather than injected into this page:
                        the body is HTML an admin can edit freely, and it must not be able
                        to restyle or script the admin console around it.
                    -->
                    <iframe id="previewFrame" title="E-mail preview" sandbox
                            style="width:100%;height:640px;border:0;background:#fff"></iframe>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var editor  = document.getElementById('messageEditor');
    var hidden  = document.getElementById('messageHtmlField');
    var subject = document.getElementById('noticeSubject');
    var frame   = document.getElementById('previewFrame');
    var subOut  = document.getElementById('previewSubject');
    var state   = document.getElementById('previewState');
    var form    = document.getElementById('noticeForm');
    if (!editor) { return; }

    var shell = <?= json_encode([
        'before' => \App\Services\EmailService::wrapTerminationNotice('<!--MSG-->', '', ''),
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    // The preview shows the finished e-mail, not just the message, so the admin sees the
    // branded shell their words will sit inside. The real body is assembled server side —
    // this is only a likeness, hence the placeholder split.
    var parts = shell.before.split('<!--MSG-->');

    function render() {
        if (frame) { frame.srcdoc = parts[0] + editor.innerHTML + (parts[1] || ''); }
        if (subOut && subject) { subOut.textContent = subject.value; }
    }

    var timer = null;
    function schedule() {
        if (state) { state.textContent = 'updating…'; }
        clearTimeout(timer);
        // Re-rendering the iframe on every keystroke makes typing feel sticky.
        timer = setTimeout(function () {
            render();
            if (state) { state.textContent = 'as it will arrive'; }
        }, 300);
    }

    editor.addEventListener('input', schedule);
    if (subject) { subject.addEventListener('input', schedule); }

    // Paste as plain text. A copy from Word or a web page carries fonts, colours and
    // hidden markup that survive badly in mail clients; the server strips it anyway, so
    // dropping it here means the editor shows the truth rather than a lie.
    editor.addEventListener('paste', function (e) {
        if (!e.clipboardData) { return; }
        e.preventDefault();
        var text = e.clipboardData.getData('text/plain');
        document.execCommand('insertText', false, text);
    });

    document.querySelectorAll('[data-cmd]').forEach(function (btn) {
        btn.addEventListener('mousedown', function (e) {
            // mousedown, not click: clicking a button would blur the editor first and
            // the browser would lose the selection the command has to act on.
            e.preventDefault();
            editor.focus();
            document.execCommand(btn.dataset.cmd, false, null);
            schedule();
        });
    });

    var linkBtn = document.getElementById('linkBtn');
    if (linkBtn) {
        linkBtn.addEventListener('mousedown', function (e) {
            e.preventDefault();
            editor.focus();
            var url = window.prompt('Link address (must start with https:// or mailto:)', 'https://');
            if (!url) { return; }
            if (!/^(https?:\/\/|mailto:)/i.test(url)) {
                window.alert('Only https://, http:// and mailto: links can be sent. That link was not added.');
                return;
            }
            document.execCommand('createLink', false, url);
            schedule();
        });
    }

    // Both buttons on this form post the editor's HTML, so fill the field for either.
    if (form) {
        form.addEventListener('submit', function (e) {
            hidden.value = editor.innerHTML;

            var send = document.getElementById('sendNoticeBtn');
            if (e.submitter !== send) { return; }   // Save draft needs no confirmation

            if (!editor.innerText.trim()) {
                e.preventDefault();
                window.alert('The message is empty. Write something before sending.');
                return;
            }
            if (!window.confirm('Send this notice to the parent now?\n\nThe termination itself is already applied — this only sends the e-mail.')) {
                e.preventDefault();
            }
        });
    }

    // The reset and skip forms post no message, so they need no wiring.
    render();
})();
</script>
