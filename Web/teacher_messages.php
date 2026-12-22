<?php
$active = 'messages';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/teacher_chat_helpers.php';
/** @var mysqli $conn */

if (!isset($_SESSION['userID'])) {
    header('Location: login.php');
    exit;
}

$userID = (int) $_SESSION['userID'];

$stmt = mysqli_prepare($conn, "
    SELECT t.id, u.username
    FROM `teachers` t
    INNER JOIN `users` u ON u.id = t.user_id
    WHERE t.user_id = ? AND u.role = 'teacher'
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $userID);
mysqli_stmt_execute($stmt);
$rs = mysqli_stmt_get_result($stmt);
$teacher = mysqli_fetch_assoc($rs);
mysqli_stmt_close($stmt);

if (!$teacher) {
    header('Location: login.php');
    exit;
}
$teacherId = (int) $teacher['id'];

// =========================================================
// Conversation list
// =========================================================
$groups = teacherChatGroups($conn, $teacherId, $userID);

$activeGroupId = isset($_GET['group_id']) ? (int) $_GET['group_id'] : 0;
$activeGroup   = null;

foreach ($groups as $g) {
    if ((int) $g['id'] === $activeGroupId) {
        $activeGroup = $g;
        break;
    }
}

if (!$activeGroup && count($groups) > 0) {
    $activeGroup = $groups[0];
    $activeGroupId = (int) $activeGroup['id'];
}

$messages = array();
$lastMessageId = 0;
$lastDay = '';
$pinnedMessages = array();

if ($activeGroup) {
    $guard = teacherChatAccess($conn, $activeGroupId, $teacherId);
    if (!$guard) {
        $activeGroup = null;
        $activeGroupId = 0;
    } else {
        $messages      = teacherChatMessages($conn, $activeGroupId, 0, 300);
        $lastMessageId = teacherChatMaxId($conn, $activeGroupId);
        $pinnedMessages = teacherChatPinned($conn, $activeGroupId, 3);
        teacherChatMarkRead($conn, $userID, $activeGroupId, $lastMessageId);

        // Opening a conversation clears its unread badge.
        foreach ($groups as &$g) {
            if ((int) $g['id'] === $activeGroupId) {
                $g['unread'] = 0;
                break;
            }
        }
        unset($g);
    }
}

$avatarPalette = array('#dbeafe', '#e9d5ff', '#fce7f3', '#d1fae5', '#fef3c7');
$chatFlash = null;
if (isset($_SESSION['teacher_chat_flash'])) {
    $chatFlash = $_SESSION['teacher_chat_flash'];
    unset($_SESSION['teacher_chat_flash']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages | TeamBox</title>
    <link rel="stylesheet" href="teacher.css?v=<?= filemtime('teacher.css') ?>">
    <link rel="stylesheet" href="assets/css/theme.css?v=<?= filemtime('assets/css/theme.css') ?>">
    <link rel="stylesheet" href="assets/css/soft-glass.css?v=<?= filemtime('assets/css/soft-glass.css') ?>">
    <link rel="stylesheet" href="assets/css/teacher_messages.css?v=<?= filemtime('assets/css/teacher_messages.css') ?>">
    <link rel="stylesheet" href="teacher_ui.css?v=<?= filemtime('teacher_ui.css') ?>">
</head>
<body class="sg-teacher">

<?php include 'teacher_nav.php'; ?>

<main class="main">
    <div class="content chat-page">
        <?php if ($chatFlash && !empty($chatFlash['message'])): ?>
            <div class="tb-alert tb-alert--<?= $chatFlash['type'] === 'error' ? 'error' : 'success' ?> chat-flash">
                <span><?= htmlspecialchars($chatFlash['message']) ?></span>
            </div>
        <?php endif; ?>

        <?php if (count($groups) === 0): ?>
            <div class="chat-shell">
                <div class="chat-empty-main">
                    No teams under your supervision yet.<br>
                    Create or assign a project first, then team conversations will appear here.
                </div>
            </div>
        <?php else: ?>
            <div class="chat-shell">

                <!-- Conversation list -->
                <aside class="chat-sidebar">
                    <div class="chat-sidebar-head">
                        <h1>Messages</h1>
                        <span><?= count($groups) ?> team<?= count($groups) === 1 ? '' : 's' ?></span>
                    </div>

                    <div class="conv-list">
                        <?php foreach ($groups as $g): ?>
                            <?php
                            $isActive = ((int) $g['id'] === $activeGroupId);
                            $unread   = (int) $g['unread'];
                            $preview  = trim((string) $g['last_content']);
                            if ($preview === '') {
                                $preview = $g['last_at'] ? 'Attachment' : 'No messages yet';
                            }
                            if (!empty($g['last_sender']) && $g['last_at']) {
                                $preview = $g['last_sender'] . ': ' . $preview;
                            }
                            ?>
                            <a class="conv-item <?= $isActive ? 'active' : '' ?>"
                               href="teacher_messages.php?group_id=<?= (int) $g['id'] ?>">
                                <div class="conv-avatar" style="background: <?= teacherChatAvatarBg($g['name'], $avatarPalette) ?>;">
                                    <?= htmlspecialchars(teacherChatInitials($g['name'])) ?>
                                </div>
                                <div class="conv-main">
                                    <div class="conv-top">
                                        <span class="conv-name"><?= htmlspecialchars($g['name']) ?></span>
                                        <span class="conv-time">
                                            <?= $g['last_at'] ? htmlspecialchars(timeAgo($g['last_at'])) : '' ?>
                                        </span>
                                    </div>
                                    <div class="conv-preview"><?= htmlspecialchars($preview) ?></div>
                                    <div class="conv-meta">
                                        <?= htmlspecialchars($g['project_name']) ?>
                                        · <?= (int) $g['member_count'] ?> member<?= (int) $g['member_count'] === 1 ? '' : 's' ?>
                                    </div>
                                </div>
                                <?php if ($unread > 0): ?>
                                    <span class="conv-badge"><?= $unread > 99 ? '99+' : $unread ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </aside>

                <!-- Thread -->
                <section class="chat-main">
                    <?php if (!$activeGroup): ?>
                        <div class="chat-empty-main">Select a team to start messaging.</div>
                    <?php else: ?>
                        <header class="chat-head">
                            <div class="chat-head-avatar">
                                <?= htmlspecialchars(teacherChatInitials($activeGroup['name'])) ?>
                            </div>
                            <div>
                                <h2><?= htmlspecialchars($activeGroup['name']) ?></h2>
                                <p>
                                    <?= htmlspecialchars($activeGroup['project_name']) ?>
                                    · <?= (int) $activeGroup['member_count'] ?> members
                                    · <?= htmlspecialchars($activeGroup['status']) ?>
                                </p>
                            </div>
                        </header>

                        <?php if (count($pinnedMessages) > 0): ?>
                            <div class="chat-pinned">
                                <div class="pinned-head">
                                    <span>📌 Pinned announcement</span>
                                    <span><?= count($pinnedMessages) ?></span>
                                </div>
                                <?php foreach ($pinnedMessages as $pin): ?>
                                    <div class="pinned-item">
                                        <div class="pinned-content"><?= nl2br(htmlspecialchars($pin['content'])) ?></div>
                                        <div class="pinned-meta">
                                            <span>
                                                <?= htmlspecialchars($pin['sender_name'] ?: 'Teacher') ?>
                                                · <?= htmlspecialchars(timeAgo($pin['pinned_at'] ?: $pin['created_at'])) ?>
                                            </span>
                                            <form method="post" action="teacher_chat_thread.php">
                                                <input type="hidden" name="action" value="unpin">
                                                <input type="hidden" name="group_id" value="<?= (int) $activeGroupId ?>">
                                                <input type="hidden" name="message_id" value="<?= (int) $pin['id'] ?>">
                                                <button type="submit" class="pinned-unpin">Unpin</button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <div class="chat-scroll" id="messageArea">
                            <?php if (count($messages) === 0): ?>
                                <div class="chat-empty-note">
                                    No messages yet. Say hello to <?= htmlspecialchars($activeGroup['name']) ?>.
                                </div>
                            <?php endif; ?>

                            <?php
                            $prevDay    = '';
                            $prevSender = '';

                            foreach ($messages as $m):
                                $msgTs      = strtotime($m['created_at']);
                                $dayKey     = date('Y-m-d', $msgTs);
                                $isMe       = ((int) $m['sender_user_id'] === $userID);
                                $senderKey  = $m['sender_user_id']
                                    ? 'u' . (int) $m['sender_user_id']
                                    : 's' . (int) $m['sender_id'];
                                $isCont     = (!$isMe && $senderKey === $prevSender && $dayKey === $prevDay);
                                $senderName = $m['sender_name'] ?: 'Unknown';
                                $roleLabel  = 'Member';
                                if ($m['sender_role'] === 'teacher')   { $roleLabel = 'Teacher'; }
                                elseif ($m['sender_role'] === 'leader') { $roleLabel = 'Team Leader'; }
                                $messageAttachments = isset($m['attachments']) ? $m['attachments'] : array();
                            ?>
                                <?php if ($dayKey !== $prevDay): ?>
                                    <div class="day-sep"><span><?= date('d M Y', $msgTs) ?></span></div>
                                <?php endif; ?>

                                <div class="msg-row <?= $isMe ? 'me' : 'them' ?> <?= $isCont ? 'cont' : '' ?>">
                                    <?php if (!$isMe): ?>
                                        <div class="msg-avatar <?= $isCont ? 'ghost' : '' ?>"
                                             style="background: <?= teacherChatAvatarBg($senderName, $avatarPalette) ?>;">
                                            <?= htmlspecialchars(teacherChatInitials($senderName)) ?>
                                        </div>
                                    <?php endif; ?>

                                    <div class="msg-body">
                                        <?php if (!$isMe && !$isCont): ?>
                                            <div class="msg-sender">
                                                <?= htmlspecialchars($senderName) ?>
                                                <span class="msg-role"><?= htmlspecialchars($roleLabel) ?></span>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (trim((string) $m['content']) !== ''): ?>
                                            <div class="msg-bubble"><?= nl2br(htmlspecialchars($m['content'])) ?></div>
                                        <?php endif; ?>

                                        <?php if (count($messageAttachments) > 0): ?>
                                            <div class="teacher-message-attachments">
                                                <?php foreach ($messageAttachments as $attachment): ?>
                                                    <?php
                                                    $attachmentExt = strtolower(pathinfo((string) $attachment['file_name'], PATHINFO_EXTENSION));
                                                    $isImageAttachment = in_array($attachmentExt, array('png', 'jpg', 'jpeg', 'gif', 'webp'), true);
                                                    $attachmentMeta = teacherChatAttachmentMeta($attachment['file_name'], $attachment['file_type']);
                                                    ?>
                                                    <?php if ($isImageAttachment): ?>
                                                        <div class="teacher-msg-image">
                                                            <a href="open_file.php?id=<?= (int) $attachment['id'] ?>" target="_blank" rel="noopener">
                                                                <img src="open_file.php?id=<?= (int) $attachment['id'] ?>"
                                                                     alt="<?= htmlspecialchars($attachment['file_name'] ?: 'Attachment') ?>">
                                                            </a>
                                                            <div>
                                                                <a href="download_file.php?id=<?= (int) $attachment['id'] ?>">
                                                                    <?= htmlspecialchars($attachment['file_name'] ?: 'Attachment') ?>
                                                                </a>
                                                                <span><?= htmlspecialchars($attachment['file_size'] ?: '') ?></span>
                                                            </div>
                                                        </div>
                                                    <?php else: ?>
                                                        <a class="msg-file-card msg-file-<?= htmlspecialchars($attachmentMeta['kind']) ?>"
                                                           href="download_file.php?id=<?= (int) $attachment['id'] ?>">
                                                            <span class="msg-file-icon" aria-hidden="true">
                                                                <?= htmlspecialchars($attachmentMeta['label']) ?>
                                                            </span>
                                                            <span class="msg-file-info">
                                                                <strong><?= htmlspecialchars($attachment['file_name'] ?: 'Attachment') ?></strong>
                                                                <small>
                                                                    <?= htmlspecialchars($attachmentMeta['extension'] ?: $attachmentMeta['label']) ?>
                                                                    <?= $attachment['file_size'] ? ' · ' . htmlspecialchars($attachment['file_size']) : '' ?>
                                                                </small>
                                                            </span>
                                                        </a>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="msg-time"><?= date('H:i', $msgTs) ?></div>
                                    </div>
                                </div>

                                <?php
                                $prevDay    = $dayKey;
                                $prevSender = $senderKey;
                            endforeach;
                            ?>
                        </div>

                        <form class="chat-composer"
                              method="post"
                              action="teacher_chat_thread.php"
                              enctype="multipart/form-data"
                              id="teacherChatForm">
                            <input type="hidden" name="group_id" value="<?= (int) $activeGroupId ?>">
                            <label class="pin-toggle">
                                <input type="checkbox" name="pin" value="1">
                                Pin as group announcement
                            </label>
                            <div class="composer-row">
                                <button type="button"
                                        class="chat-attach-button"
                                        id="teacherAttachButton"
                                        title="Upload file"
                                        aria-label="Upload file">+</button>
                                <input type="file"
                                       id="teacherChatFile"
                                       name="chatFiles[]"
                                       multiple
                                       hidden
                                       accept="<?php echo htmlspecialchars(teamboxUploadAccept('standard'), ENT_QUOTES, 'UTF-8'); ?>">
                                <textarea id="messageInput" name="content" maxlength="1000" rows="1"
                                          placeholder="Message <?= htmlspecialchars($activeGroup['name']) ?>..."></textarea>
                                <button type="button"
                                        class="teacher-emoji-button"
                                        id="teacherEmojiButton"
                                        title="Insert emoji"
                                        aria-label="Insert emoji">😊</button>
                                <button type="submit" class="chat-send" id="sendButton" disabled>Send</button>
                            </div>
                            <div class="teacher-selected-files" id="teacherSelectedFiles" hidden></div>
                            <div class="teacher-emoji-picker" id="teacherEmojiPicker" hidden>
                                <div class="teacher-emoji-picker-head">
                                    <span>Emojis</span>
                                    <button type="button" id="teacherEmojiClose" aria-label="Close emoji picker">✕</button>
                                </div>
                                <div class="teacher-emoji-categories">
                                    <button type="button" class="active" data-category="smileys">😀</button>
                                    <button type="button" data-category="gestures">👍</button>
                                    <button type="button" data-category="hearts">❤️</button>
                                    <button type="button" data-category="animals">🐶</button>
                                    <button type="button" data-category="food">🍔</button>
                                    <button type="button" data-category="objects">💡</button>
                                    <button type="button" data-category="symbols">✅</button>
                                </div>
                                <div class="teacher-emoji-grid" id="teacherEmojiGrid"></div>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>

            </div>
        <?php endif; ?>

    </div>
</main>

<?php if ($activeGroup): ?>
<script>
(function () {
    var area  = document.getElementById('messageArea');
    var input = document.getElementById('messageInput');
    var send  = document.getElementById('sendButton');
    var form = document.getElementById('teacherChatForm');
    var fileInput = document.getElementById('teacherChatFile');
    var attachButton = document.getElementById('teacherAttachButton');
    var selectedFiles = document.getElementById('teacherSelectedFiles');
    var selectedFilesStore = [];
    var groupId = <?= (int) $activeGroupId ?>;
    var lastId  = <?= (int) $lastMessageId ?>;
    var lastDay = '<?= $messages ? date('Y-m-d', strtotime(end($messages)['created_at'])) : '' ?>';

    function nearBottom() {
        return area.scrollHeight - area.scrollTop - area.clientHeight < 120;
    }

    function scrollToBottom() {
        area.scrollTop = area.scrollHeight;
    }

    function addDay(dayLabel) {
        var sep = document.createElement('div');
        sep.className = 'day-sep';
        var span = document.createElement('span');
        span.textContent = dayLabel;
        sep.appendChild(span);
        area.appendChild(sep);
    }

    function addMessage(m) {
        if (m.day !== lastDay) {
            addDay(m.day_label);
            lastDay = m.day;
        }

        var row = document.createElement('div');
        row.className = 'msg-row ' + (m.is_me ? 'me' : 'them');

        if (!m.is_me) {
            var av = document.createElement('div');
            av.className = 'msg-avatar';
            av.style.background = m.avatar_bg;
            av.textContent = m.initials;
            row.appendChild(av);
        }

        var body = document.createElement('div');
        body.className = 'msg-body';

        if (!m.is_me) {
            var who = document.createElement('div');
            who.className = 'msg-sender';
            who.textContent = m.sender_name;
            var role = document.createElement('span');
            role.className = 'msg-role';
            role.textContent = m.role_label;
            who.appendChild(role);
            body.appendChild(who);
        }

        if (m.content !== '') {
            var bubble = document.createElement('div');
            bubble.className = 'msg-bubble';
            bubble.textContent = m.content;
            body.appendChild(bubble);
        }

        var attachments = Array.isArray(m.attachments) ? m.attachments.slice() : [];
        if (attachments.length === 0 && m.attachment_id) {
            attachments.push({
                id: m.attachment_id,
                name: m.attachment_name || 'Attachment',
                size: m.attachment_size || '',
                type: m.attachment_type || '',
                kind: m.attachment_kind || 'file',
                label: m.attachment_label || 'FILE'
            });
        }

        if (attachments.length > 0) {
            var attachmentList = document.createElement('div');
            attachmentList.className = 'teacher-message-attachments';

            attachments.forEach(function (attachment) {
                var extension = (attachment.name || '').split('.').pop().toLowerCase();
                var isImage = ['png', 'jpg', 'jpeg', 'gif', 'webp'].indexOf(extension) !== -1;

                if (isImage) {
                    var imageWrap = document.createElement('div');
                    imageWrap.className = 'teacher-msg-image';
                    var imageLink = document.createElement('a');
                    imageLink.href = 'open_file.php?id=' + attachment.id;
                    imageLink.target = '_blank';
                    imageLink.rel = 'noopener';
                    var image = document.createElement('img');
                    image.src = 'open_file.php?id=' + attachment.id;
                    image.alt = attachment.name || 'Attachment';
                    imageLink.appendChild(image);
                    imageWrap.appendChild(imageLink);

                    var imageMeta = document.createElement('div');
                    var downloadLink = document.createElement('a');
                    downloadLink.href = 'download_file.php?id=' + attachment.id;
                    downloadLink.textContent = attachment.name || 'Attachment';
                    var imageSize = document.createElement('span');
                    imageSize.textContent = attachment.size || '';
                    imageMeta.appendChild(downloadLink);
                    imageMeta.appendChild(imageSize);
                    imageWrap.appendChild(imageMeta);
                    attachmentList.appendChild(imageWrap);
                } else {
                    var fileCard = document.createElement('a');
                    var fileKind = attachment.kind || 'file';
                    var fileLabel = attachment.label || attachment.type || 'FILE';
                    fileCard.className = 'msg-file-card msg-file-' + fileKind;
                    fileCard.href = 'download_file.php?id=' + attachment.id;

                    var fileIcon = document.createElement('span');
                    fileIcon.className = 'msg-file-icon';
                    fileIcon.setAttribute('aria-hidden', 'true');
                    fileIcon.textContent = fileLabel;
                    fileCard.appendChild(fileIcon);

                    var fileInfo = document.createElement('span');
                    fileInfo.className = 'msg-file-info';
                    var fileName = document.createElement('strong');
                    fileName.textContent = attachment.name || 'Attachment';
                    var fileMeta = document.createElement('small');
                    fileMeta.textContent = (attachment.type || fileLabel)
                        + (attachment.size ? ' · ' + attachment.size : '');
                    fileInfo.appendChild(fileName);
                    fileInfo.appendChild(fileMeta);
                    fileCard.appendChild(fileInfo);
                    attachmentList.appendChild(fileCard);
                }
            });
            body.appendChild(attachmentList);
        }

        var time = document.createElement('div');
        time.className = 'msg-time';
        time.textContent = m.time_label;
        body.appendChild(time);

        row.appendChild(body);
        area.appendChild(row);
    }

    scrollToBottom();

    function updateSendState() {
        var hasFile = selectedFilesStore.length > 0;
        send.disabled = input.value.trim() === '' && !hasFile;
        input.style.height = '42px';
        input.style.height = Math.min(input.scrollHeight, 110) + 'px';
    }

    function syncFileInput() {
        if (!fileInput || typeof DataTransfer === 'undefined') {
            return;
        }
        var transfer = new DataTransfer();
        selectedFilesStore.forEach(function (file) {
            transfer.items.add(file);
        });
        fileInput.files = transfer.files;
    }

    function renderSelectedFiles() {
        if (!selectedFiles) {
            return;
        }
        selectedFiles.innerHTML = '';
        selectedFilesStore.forEach(function (file, index) {
            var item = document.createElement('div');
            item.className = 'teacher-selected-file-item';

            var name = document.createElement('span');
            name.textContent = file.name;
            item.appendChild(name);

            var removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.textContent = '×';
            removeButton.title = 'Remove this file';
            removeButton.setAttribute('aria-label', 'Remove ' + file.name);
            removeButton.addEventListener('click', function () {
                selectedFilesStore.splice(index, 1);
                syncFileInput();
                renderSelectedFiles();
                updateSendState();
            });
            item.appendChild(removeButton);
            selectedFiles.appendChild(item);
        });
        selectedFiles.hidden = selectedFilesStore.length === 0;
        attachButton.classList.toggle('has-file', selectedFilesStore.length > 0);
    }

    input.addEventListener('input', updateSendState);

    attachButton.addEventListener('click', function () {
        fileInput.click();
    });

    fileInput.addEventListener('change', function () {
        var newlySelected = fileInput.files
            ? Array.prototype.slice.call(fileInput.files)
            : [];
        var overflowed = false;

        if (typeof DataTransfer === 'undefined') {
            if (newlySelected.length > 10) {
                alert('You can attach a maximum of 10 files to one message.');
            }
            selectedFilesStore = newlySelected.slice(0, 10);
            renderSelectedFiles();
            updateSendState();
            input.focus();
            return;
        }

        newlySelected.forEach(function (file) {
            var duplicate = selectedFilesStore.some(function (existingFile) {
                return existingFile.name === file.name
                    && existingFile.size === file.size
                    && existingFile.lastModified === file.lastModified;
            });
            if (duplicate) {
                return;
            }
            if (selectedFilesStore.length >= 10) {
                overflowed = true;
                return;
            }
            selectedFilesStore.push(file);
        });

        if (overflowed) {
            alert('You can attach a maximum of 10 files to one message.');
        }
        syncFileInput();
        renderSelectedFiles();
        updateSendState();
        input.focus();
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            var hasFile = selectedFilesStore.length > 0;
            if (input.value.trim() !== '' || hasFile) {
                form.submit();
            }
        }
    });

    updateSendState();

    (function () {
        var emojiButton = document.getElementById('teacherEmojiButton');
        var picker = document.getElementById('teacherEmojiPicker');
        var closeButton = document.getElementById('teacherEmojiClose');
        var grid = document.getElementById('teacherEmojiGrid');
        var categoryButtons = Array.prototype.slice.call(
            picker.querySelectorAll('[data-category]')
        );
        var currentCategory = 'smileys';
        var emojis = {
            smileys: [
                '😀','😃','😄','😁','😆','😅','😂','🤣','😊','😇',
                '🙂','🙃','😉','😌','😍','🥰','😘','😋','😎','🥳',
                '🤔','🤭','🤫','🙄','😴','🥺','😢','😭','😤','😱'
            ],
            gestures: [
                '👍','👎','👌','✌️','🤞','🤟','🤘','🤙','👈','👉',
                '👆','👇','☝️','✋','🤚','👋','🤝','🙏','👏','🙌'
            ],
            hearts: [
                '❤️','🧡','💛','💚','💙','💜','🖤','🤍','🤎','💔',
                '❣️','💕','💞','💓','💗','💖','💘','💝','💟','💌'
            ],
            animals: [
                '🐶','🐱','🐭','🐹','🐰','🦊','🐻','🐼','🐨','🐯',
                '🦁','🐮','🐷','🐸','🐵','🐧','🐦','🐤','🦆','🦉'
            ],
            food: [
                '🍏','🍎','🍐','🍊','🍋','🍌','🍉','🍇','🍓','🍒',
                '🍑','🥭','🍍','🥝','🍅','🥑','🥦','🥕','🍞','🍕'
            ],
            objects: [
                '💡','🔦','🕯️','💻','📱','⌨️','🖥️','🖱️','📚','📝',
                '📌','📎','🔗','📊','📈','📅','⏰','🎯','🚀','🛠️'
            ],
            symbols: [
                '✅','❌','⭕','🚫','💯','🔴','🟠','🟡','🟢','🔵',
                '🟣','⚫','⚪','🟤','🔶','🔷','🔸','🔹','➕','➖'
            ]
        };

        function renderCategory(category) {
            currentCategory = category;
            grid.innerHTML = '';
            categoryButtons.forEach(function (button) {
                button.classList.toggle(
                    'active',
                    button.getAttribute('data-category') === category
                );
            });
            (emojis[category] || []).forEach(function (emoji) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'teacher-emoji-item';
                button.textContent = emoji;
                button.title = emoji;
                button.addEventListener('click', function () {
                    insertEmoji(emoji);
                });
                grid.appendChild(button);
            });
        }

        function insertEmoji(emoji) {
            var start = input.selectionStart || 0;
            var end = input.selectionEnd || 0;
            input.value = input.value.slice(0, start) + emoji + input.value.slice(end);
            var position = start + emoji.length;
            input.setSelectionRange(position, position);
            input.focus();
            updateSendState();
        }

        function openPicker() {
            picker.hidden = false;
            emojiButton.classList.add('active');
            renderCategory(currentCategory);
        }

        function closePicker() {
            picker.hidden = true;
            emojiButton.classList.remove('active');
        }

        emojiButton.addEventListener('click', function (event) {
            event.stopPropagation();
            if (picker.hidden) {
                openPicker();
            } else {
                closePicker();
            }
        });
        closeButton.addEventListener('click', closePicker);
        categoryButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                renderCategory(button.getAttribute('data-category'));
            });
        });
        document.addEventListener('click', function (event) {
            if (!picker.contains(event.target) && event.target !== emojiButton) {
                closePicker();
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                closePicker();
            }
        });
        renderCategory(currentCategory);
    })();

    setInterval(function () {
        var visible = document.visibilityState === 'visible' ? '1' : '0';
        fetch('teacher_chat_feed.php?group_id=' + groupId + '&after_id=' + lastId + '&visible=' + visible, {
            headers: { 'Accept': 'application/json' }
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (!data || !data.messages || data.messages.length === 0) return;
            var wasNearBottom = nearBottom();
            data.messages.forEach(function (m) {
                addMessage(m);
                if (m.id > lastId) lastId = m.id;
            });
            if (wasNearBottom) scrollToBottom();
        })
        .catch(function () {});
    }, 3000);
})();
</script>
<?php endif; ?>

<script src="teacher_ui.js?v=<?= filemtime('teacher_ui.js') ?>"></script>
</body>
</html>
