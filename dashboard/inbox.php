<?php
/**
 * SafeSpace – Inbox / Messaging Page
 * Conversation list + real-time chat view using AJAX polling.
 */

require_once '../config/config.php';
require_once __DIR__ . '/messaging_lib.php';
require_login();
check_session_timeout();

// Refresh user session data in case role/type changed (e.g., volunteer approval)
if (function_exists('refresh_user_session_from_db')) {
    refresh_user_session_from_db();
}

$user_id = (int)get_user_id();
$user_type = get_user_type();
$conn = Database::getInstance()->getConnection();

// Pre-select a conversation if ?conversation_id is passed
$active_conv = (int)($_GET['conversation_id'] ?? 0);
// Or start new chat with a user
$new_chat_user = (int)($_GET['user_id'] ?? ($_GET['start_with'] ?? 0));

if ($new_chat_user > 0 && $new_chat_user !== $user_id) {
    $perm = ss_can_message($conn, $user_id, $new_chat_user);
    if ($perm['allowed']) {
        $active_conv = ss_get_or_create_conversation($conn, $user_id, $new_chat_user);
        if (!$active_conv) {
            set_flash_message('error', 'Messaging is not configured yet. Please import database/migrations_messaging.sql.');
            $active_conv = 0;
        }
    } else {
        set_flash_message('error', $perm['reason']);
    }
}

// Get blocked users list for UI
$blocked_ids = [];
if (function_exists('ss_db_table_exists') && ss_db_table_exists($conn, 'user_blocks')) {
    $blocked_stmt = $conn->prepare("SELECT blocked_user_id FROM user_blocks WHERE blocker_user_id = ?");
    if ($blocked_stmt) {
        $blocked_stmt->bind_param('i', $user_id);
        $blocked_stmt->execute();
        $blocked_res = $blocked_stmt->get_result();
        while ($row = $blocked_res->fetch_assoc()) {
            $blocked_ids[] = (int)$row['blocked_user_id'];
        }
        $blocked_stmt->close();
    } else {
        // If schema is missing/outdated, don't fatal — just render without block UI state.
        if (defined('APP_DEBUG') && APP_DEBUG) {
            error_log('Inbox: failed to prepare user_blocks query: ' . $conn->error);
        }
    }
}

$flash = get_flash_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inbox | Safe Space</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="stylesheet" href="includes/dashboard-layout.css">
    <style>
        .inbox-container {
            display: grid;
            grid-template-columns: 340px 1fr;
            height: calc(100vh - 64px);
            overflow: hidden;
        }

        /* ── Conversation List ── */
        .conv-list {
            border-right: 1px solid var(--border-soft);
            display: flex;
            flex-direction: column;
            background: var(--bg-card);
        }

        .conv-list-header {
            padding: 16px;
            border-bottom: 1px solid var(--border-soft);
            font-weight: 900;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .conv-list-body {
            flex: 1;
            overflow-y: auto;
        }

        /* ── Find User Search Styling ── */
        #findUserInput {
            transition: all 0.15s;
            background: var(--bg-card) !important;
            border: 1px solid var(--border-soft) !important;
            color: var(--text-primary) !important;
        }

        #findUserInput:focus {
            outline: none;
            border-color: var(--primary-color) !important;
            box-shadow: 0 0 0 2px rgba(57, 255, 20, 0.1);
            background: var(--bg-card) !important;
        }

        #findUserResults {
            animation: slideDown 0.2s ease-out;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-5px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .btn-message-user {
            transition: all 0.15s;
        }

        .btn-message-user:hover:not(.disabled) {
            transform: translateY(-1px);
            opacity: 0.9;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        }

        .btn-message-user.disabled {
            cursor: not-allowed;
        }

        .conv-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            cursor: pointer;
            border-bottom: 1px solid var(--border-soft);
            transition: background 0.15s;
            position: relative;
        }

        .conv-item:hover, .conv-item.active {
            background: rgba(57, 255, 20, 0.08);
        }

        .conv-item .avatar {
            width: 44px;
            height: 44px;
            border-radius: 999px;
            background: rgba(240, 247, 244, 0.08);
            color: var(--text-primary);
            border: 1px solid rgba(57, 255, 20, 0.20);
            display: grid;
            place-items: center;
            font-weight: 900;
            font-size: 16px;
            flex-shrink: 0;
            overflow: hidden;
        }

        .conv-item .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .conv-item .conv-meta {
            flex: 1;
            min-width: 0;
        }

        .conv-item .conv-name {
            font-weight: 800;
            color: var(--text-primary);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            font-size: 0.95rem;
        }

        .conv-item .conv-preview {
            color: var(--text-secondary);
            font-size: 0.85rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            margin-top: 2px;
        }

        .conv-item .conv-time {
            font-size: 0.75rem;
            color: var(--text-secondary);
            white-space: nowrap;
        }

        .conv-item .unread-badge {
            background: var(--accent-primary);
            color: #071009;
            border-radius: 999px;
            padding: 2px 8px;
            font-size: 0.75rem;
            font-weight: 900;
            min-width: 20px;
            text-align: center;
        }

        .conv-item .conv-right {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 4px;
        }

        .conv-item .type-badge {
            font-size: 0.7rem;
            padding: 1px 6px;
            border-radius: 6px;
            font-weight: 800;
            text-transform: uppercase;
        }

        .type-badge.professional { background: rgba(57, 255, 20, 0.12); color: var(--text-primary); border: 1px solid rgba(57, 255, 20, 0.18); }
        .type-badge.patient { background: rgba(59,130,246,0.12); color: #1e40af; }
        .type-badge.volunteer { background: rgba(168,85,247,0.12); color: #6b21a8; }

        /* ── Chat Area ── */
        .chat-area {
            display: flex;
            flex-direction: column;
            background: var(--bg-page);
        }

        .chat-header {
            padding: 14px 20px;
            border-bottom: 1px solid var(--border-soft);
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: var(--bg-card);
        }

        .chat-header-left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .chat-header .avatar {
            width: 38px;
            height: 38px;
            border-radius: 999px;
            background: rgba(240, 247, 244, 0.08);
            color: var(--text-primary);
            border: 1px solid rgba(57, 255, 20, 0.20);
            display: grid;
            place-items: center;
            font-weight: 900;
            font-size: 14px;
            overflow: hidden;
        }

        .chat-header .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .chat-header-name {
            font-weight: 900;
            font-size: 1rem;
        }

        .chat-header-actions {
            display: flex;
            gap: 6px;
        }

        .chat-header-actions button {
            appearance: none;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            border-radius: 8px;
            padding: 6px 12px;
            cursor: pointer;
            font-weight: 800;
            font-size: 0.82rem;
            color: var(--text-primary);
            transition: background 0.15s;
        }

        .chat-header-actions button:hover {
            background: rgba(57, 255, 20, 0.10);
        }

        .chat-header-actions button.danger {
            color: #c72e2e;
            border-color: rgba(235,87,87,0.25);
        }

        .chat-header-actions button.danger:hover {
            background: rgba(235,87,87,0.12);
        }

        /* Three-dot menu */
        .chat-dots-menu {
            position: relative;
        }

        .chat-dots-btn {
            appearance: none;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            border-radius: 8px;
            padding: 6px 10px;
            cursor: pointer;
            font-size: 18px;
            line-height: 1;
        }

        .chat-dots-dropdown {
            display: none;
            position: absolute;
            right: 0;
            top: 100%;
            margin-top: 4px;
            background: var(--bg-card);
            border: 1px solid var(--border-soft);
            border-radius: 10px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.12);
            z-index: 100;
            min-width: 180px;
            overflow: hidden;
        }

        .chat-dots-dropdown.show { display: block; }

        .chat-dots-dropdown button {
            display: block;
            width: 100%;
            text-align: left;
            padding: 10px 14px;
            border: none;
            background: none;
            cursor: pointer;
            font-weight: 700;
            font-size: 0.88rem;
            color: var(--text-primary);
        }

        .chat-dots-dropdown button:hover {
            background: rgba(57, 255, 20, 0.10);
        }

        .chat-dots-dropdown button.danger { color: #c72e2e; }

        /* Messages */
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .msg-bubble {
            max-width: 65%;
            padding: 10px 14px;
            border-radius: 16px;
            font-size: 0.93rem;
            line-height: 1.45;
            word-wrap: break-word;
            position: relative;
        }

        .msg-bubble.me {
            align-self: flex-end;
            background: rgba(57, 255, 20, 0.16);
            border-bottom-right-radius: 4px;
        }

        .msg-bubble.them {
            align-self: flex-start;
            background: var(--bg-soft);
            border-bottom-left-radius: 4px;
        }

        .msg-time {
            font-size: 0.7rem;
            color: var(--text-secondary);
            margin-top: 4px;
            text-align: right;
        }

        .msg-media img, .msg-media video {
            max-width: 100%;
            max-height: 300px;
            border-radius: 10px;
            margin-top: 6px;
        }

        /* Input area */
        .chat-input-area {
            padding: 12px 20px;
            border-top: 1px solid var(--border-soft);
            display: flex;
            align-items: flex-end;
            gap: 10px;
            background: var(--bg-card);
        }

        .chat-input-area textarea {
            flex: 1;
            border: 1px solid var(--border-soft);
            border-radius: 12px;
            padding: 10px 14px;
            font-family: inherit;
            font-size: 0.93rem;
            resize: none;
            min-height: 42px;
            max-height: 120px;
            background: var(--bg-soft);
            color: var(--text-primary);
        }

        .chat-input-area textarea:focus {
            outline: none;
            border-color: var(--accent-primary);
        }

        .chat-input-area .btn-attach {
            appearance: none;
            border: 1px solid var(--border-soft);
            background: var(--bg-soft);
            border-radius: 10px;
            padding: 10px;
            cursor: pointer;
            display: grid;
            place-items: center;
        }

        .chat-input-area .btn-send {
            appearance: none;
            border: 1px solid rgba(57, 255, 20, 0.30);
            background: linear-gradient(135deg, rgba(57, 255, 20, 0.92), rgba(57, 255, 20, 0.74));
            color: #071009;
            border-radius: 10px;
            padding: 10px 18px;
            font-weight: 900;
            cursor: pointer;
            transition: opacity 0.15s;
        }

        .chat-input-area .btn-send:hover { opacity: 0.85; }

        /* Empty state */
        .chat-empty {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: var(--text-secondary);
            gap: 10px;
        }

        .chat-empty svg { opacity: 0.4; }

        .conv-empty {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-secondary);
        }

        /* Alert */
        .inbox-alert {
            padding: 10px 16px;
            background: rgba(235,87,87,0.12);
            color: #8b1f1f;
            border-radius: 10px;
            margin: 12px 16px 0;
            font-size: 0.9rem;
            font-weight: 700;
        }

        .inbox-alert.success {
            background: rgba(111,207,151,0.15);
            color: #1f5b3a;
        }

        .chat-alert {
            margin: 12px 20px 0;
        }

        .chat-input-area button:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }

        .chat-input-area .btn-attach.disabled {
            opacity: 0.55;
            pointer-events: none;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .inbox-container {
                grid-template-columns: 1fr;
            }
            .conv-list { display: none; }
            .conv-list.mobile-show { display: flex; }
            .chat-area.mobile-hide { display: none; }
        }

        /* File preview */
        .file-preview {
            display: none;
            padding: 8px 16px;
            background: var(--bg-soft);
            border-top: 1px solid var(--border-soft);
            font-size: 0.85rem;
            align-items: center;
            gap: 8px;
        }

        .file-preview.show { display: flex; }

        .file-preview .remove-file {
            cursor: pointer;
            color: #c72e2e;
            font-weight: 900;
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content" style="overflow: hidden;">
            <div class="top-bar">
                <h2 style="margin: 0; font-size: 18px; color: var(--text-primary);">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" style="display:inline-block;margin-right:8px;vertical-align:middle;"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    Inbox
                </h2>
                <div class="top-bar-right">
                    <?php include 'includes/notification_dropdown.php'; ?>
                </div>
            </div>

            <?php if ($flash): ?>
                <div class="inbox-alert <?php echo ($flash['type'] ?? '') === 'success' ? 'success' : ''; ?>">
                    <?php echo htmlspecialchars($flash['message'] ?? ''); ?>
                </div>
            <?php endif; ?>

            <div class="inbox-container">
                <!-- Conversation List -->
                <div class="conv-list" id="convList">
                    <div class="conv-list-header">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        Conversations
                    </div>
                    
                    <!-- Find User Section -->
                    <div style="padding: 12px 16px; border-bottom: 1px solid var(--border-soft); background: var(--bg-card);">
                        <label style="display: block; font-size: 0.85rem; font-weight: 700; margin-bottom: 6px; color: var(--text-primary);">Find & Message User</label>
                        <input 
                            type="text" 
                            id="findUserInput" 
                            placeholder="Name, User ID, or email..." 
                            style="width: 100%; padding: 8px 10px; border-radius: 10px; font-size: 0.9rem;"
                            onkeyup="searchUsersForMessaging(this.value)"
                        >
                        <div id="findUserResults" style="margin-top: 8px; display: none; max-height: 200px; overflow-y: auto;"></div>
                    </div>

                    <div class="conv-list-body" id="convListBody">
                        <div class="conv-empty">Loading conversations...</div>
                    </div>
                </div>

                <!-- Chat Area -->
                <div class="chat-area" id="chatArea">
                    <div class="chat-empty" id="chatEmpty">
                        <svg viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <p style="font-weight:700;">Select a conversation to start chatting</p>
                        <p style="font-size:0.88rem;">Your messages are private and secure</p>
                    </div>

                    <!-- Chat view (hidden until conversation selected) -->
                    <div id="chatView" style="display:none; flex-direction:column; height:100%;">
                        <div class="chat-header" id="chatHeader">
                            <div class="chat-header-left">
                                <div class="avatar" id="chatAvatar"></div>
                                <div>
                                    <div class="chat-header-name" id="chatName"></div>
                                    <div style="font-size:0.78rem;color:var(--text-secondary);" id="chatTypeBadge"></div>
                                </div>
                            </div>
                            <div class="chat-header-actions">
                                <div class="chat-dots-menu">
                                    <button class="chat-dots-btn" onclick="toggleDotsMenu()" title="Options">⋯</button>
                                    <div class="chat-dots-dropdown" id="chatDotsDropdown">
                                        <button onclick="deleteConversation()">🗑 Delete conversation</button>
                                        <button id="btnBlock" onclick="blockUser()">🚫 Block user</button>
                                        <button id="btnDisable" style="display:none;" onclick="disableMessaging()" class="danger">⛔ Conclude messaging</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="inbox-alert chat-alert" id="chatNotice" style="display:none;"></div>

                        <div class="chat-messages" id="chatMessages"></div>

                        <div class="file-preview" id="filePreview">
                            <span id="filePreviewName"></span>
                            <span class="remove-file" onclick="removeFile()">✕</span>
                        </div>

                        <div class="chat-input-area" id="chatInputArea">
                            <label class="btn-attach" id="btnAttach" title="Attach image/video">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                <input type="file" id="fileInput" accept="image/*,video/*" style="display:none;" onchange="handleFileSelect(this)">
                            </label>
                            <textarea id="msgInput" placeholder="Type a message..." rows="1" onkeydown="handleInputKey(event)"></textarea>
                            <button class="btn-send" id="btnSend" onclick="sendMessage()">Send</button>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script>
    const MY_USER_ID = <?php echo $user_id; ?>;
    const MY_USER_TYPE = <?php echo json_encode($user_type); ?>;
    const BLOCKED_IDS = <?php echo json_encode($blocked_ids); ?>;
    const SITE_URL = <?php echo json_encode(SITE_URL); ?>;
    const HANDLER = 'messaging_handler.php';

    function userTypeLabel(type) {
        const t = (type || '').toString().toLowerCase();
        if (t === 'patient') return 'Community Member';
        if (t === 'volunteer') return 'Volunteer';
        if (t === 'professional') return 'Professional';
        if (!t) return '';
        return t.charAt(0).toUpperCase() + t.slice(1);
    }

    let activeConvId = <?php echo $active_conv ?: 0; ?>;
    let activeOtherUserId = 0;
    let activeOtherType = '';
    let lastMessageId = 0;
    let pollTimer = null;
    let selectedFile = null;

    const CONCLUDED_REASON = 'Messaging has been concluded by the professional.';

    // ─── Conversation List ───
    async function loadConversations() {
        try {
            const res = await fetch(HANDLER + '?action=get_conversations');
            const data = await res.json();
            renderConversations(data.conversations || []);
        } catch (e) {
            document.getElementById('convListBody').innerHTML = '<div class="conv-empty">Failed to load conversations.</div>';
        }
    }

    function renderConversations(convs) {
        const body = document.getElementById('convListBody');
        if (convs.length === 0) {
            body.innerHTML = '<div class="conv-empty">No conversations yet.<br>Start a conversation from a professional\'s profile.</div>';
            return;
        }
        body.innerHTML = convs.map(c => {
            const initial = (c.other_name || '?')[0].toUpperCase();
            const avatarHtml = c.other_avatar
                ? `<img src="${SITE_URL}${c.other_avatar}" alt="">`
                : initial;
            // Only use the actual type from database, don't default to 'patient' if missing
            const typeClass = c.other_user_type ? c.other_user_type : 'unknown';
            const timeFmt = c.last_time ? formatTime(c.last_time) : '';
            const unread = c.unread_count > 0
                ? `<span class="unread-badge">${c.unread_count}</span>`
                : '';
            const activeClass = c.conversation_id === activeConvId ? 'active' : '';
            return `
                <div class="conv-item ${activeClass}" onclick="openConversation(${c.conversation_id}, ${c.other_user_id}, '${escapeHtml(c.other_name)}', '${c.other_avatar || ''}', '${c.other_user_type}')">
                    <div class="avatar">${avatarHtml}</div>
                    <div class="conv-meta">
                        <div class="conv-name">${escapeHtml(c.other_name)}</div>
                        <div class="conv-preview">${escapeHtml(c.last_message)}</div>
                    </div>
                    <div class="conv-right">
                        <span class="conv-time">${timeFmt}</span>
                        ${unread}
                        ${c.other_user_type ? `<span class="type-badge ${typeClass}">${userTypeLabel(typeClass)}</span>` : ''}
                    </div>
                </div>
            `;
        }).join('');
    }

    // ─── Open Conversation ───
    async function openConversation(convId, otherUid, otherName, otherAvatar, otherType) {
        activeConvId = convId;
        activeOtherUserId = otherUid;
        activeOtherType = otherType;
        lastMessageId = 0;

        // Update UI
        document.getElementById('chatEmpty').style.display = 'none';
        const chatView = document.getElementById('chatView');
        chatView.style.display = 'flex';

        // Header
        const initial = (otherName || '?')[0].toUpperCase();
        document.getElementById('chatAvatar').innerHTML = otherAvatar
            ? `<img src="${SITE_URL}${otherAvatar}" alt="">` : initial;
        document.getElementById('chatName').textContent = otherName;
        document.getElementById('chatTypeBadge').textContent = userTypeLabel(otherType);

        // Show disable button only for professionals viewing a non-professional
        const btnDisable = document.getElementById('btnDisable');
        btnDisable.style.display = (MY_USER_TYPE === 'professional' && otherType !== 'professional') ? 'block' : 'none';

        // Block button text
        const btnBlock = document.getElementById('btnBlock');
        btnBlock.textContent = BLOCKED_IDS.includes(otherUid) ? '✅ Unblock user' : '🚫 Block user';

        // Mark active in list
        document.querySelectorAll('.conv-item').forEach(el => el.classList.remove('active'));
        const items = document.querySelectorAll('.conv-item');
        items.forEach(el => {
            if (el.onclick && el.onclick.toString().includes(convId + ',')) {
                el.classList.add('active');
            }
        });

        // Load messages
        await loadMessages(convId);
        startPolling();
    }

    async function loadMessages(convId) {
        const container = document.getElementById('chatMessages');
        container.innerHTML = '<div style="text-align:center;color:var(--text-secondary);padding:20px;">Loading...</div>';
        try {
            const res = await fetch(HANDLER + '?action=get_messages&conversation_id=' + convId);
            const data = await res.json();
            if (data.error) {
                container.innerHTML = `<div style="text-align:center;color:#c72e2e;padding:20px;">${data.error}</div>`;
                return;
            }
            renderMessages(data.messages || []);

            // Show concluded notice (mainly for professional inbox) and disable input.
            const isConcluded = (data.messaging_allowed === false && data.messaging_reason === CONCLUDED_REASON);
            setConcludedState(isConcluded, data.messaging_reason || CONCLUDED_REASON);
        } catch (e) {
            container.innerHTML = '<div style="text-align:center;color:#c72e2e;padding:20px;">Failed to load messages.</div>';
        }
    }

    function setConcludedState(isConcluded, reasonText) {
        const notice = document.getElementById('chatNotice');
        const input = document.getElementById('msgInput');
        const sendBtn = document.getElementById('btnSend');
        const fileInput = document.getElementById('fileInput');
        const attach = document.getElementById('btnAttach');

        if (isConcluded) {
            notice.textContent = reasonText || CONCLUDED_REASON;
            notice.style.display = 'block';
            input.disabled = true;
            sendBtn.disabled = true;
            fileInput.disabled = true;
            attach.classList.add('disabled');
            input.placeholder = 'Messaging concluded.';
            removeFile();
        } else {
            notice.textContent = '';
            notice.style.display = 'none';
            input.disabled = false;
            sendBtn.disabled = false;
            fileInput.disabled = false;
            attach.classList.remove('disabled');
            input.placeholder = 'Type a message...';
        }
    }

    function renderMessages(msgs) {
        const container = document.getElementById('chatMessages');
        if (msgs.length === 0) {
            container.innerHTML = '<div style="text-align:center;color:var(--text-secondary);padding:40px;">No messages yet. Say hello! 👋</div>';
            return;
        }
        container.innerHTML = msgs.map(m => renderBubble(m)).join('');
        if (msgs.length > 0) {
            lastMessageId = msgs[msgs.length - 1].message_id;
        }
        container.scrollTop = container.scrollHeight;
    }

    function renderBubble(m) {
        const cls = m.is_me ? 'me' : 'them';
        let mediaHtml = '';
        if (m.media_path) {
            if (m.type === 'image') {
                mediaHtml = `<div class="msg-media"><img src="${SITE_URL}${m.media_path}" alt="Image" onclick="window.open('${SITE_URL}${m.media_path}','_blank')"></div>`;
            } else if (m.type === 'video') {
                mediaHtml = `<div class="msg-media"><video controls src="${SITE_URL}${m.media_path}"></video></div>`;
            }
        }
        const textHtml = m.content ? `<div>${m.content}</div>` : '';
        return `
            <div class="msg-bubble ${cls}" data-msgid="${m.message_id}">
                ${textHtml}
                ${mediaHtml}
                <div class="msg-time">${formatTime(m.time)}</div>
            </div>
        `;
    }

    // ─── Send Message ───
    async function sendMessage() {
        const input = document.getElementById('msgInput');
        const content = input.value.trim();
        const fileInput = document.getElementById('fileInput');

        if (!content && !selectedFile) return;

        const formData = new FormData();
        formData.append('action', 'send_message');
        formData.append('conversation_id', activeConvId);
        formData.append('to_user_id', activeOtherUserId);
        formData.append('content', content);

        if (selectedFile) {
            formData.append('media', selectedFile);
        }

        input.value = '';
        removeFile();

        try {
            const res = await fetch(HANDLER, { method: 'POST', body: formData });
            const data = await res.json();
            if (data.error) {
                alert(data.error);
                return;
            }
            if (data.conversation_id && data.conversation_id !== activeConvId) {
                activeConvId = data.conversation_id;
            }
            // Immediately poll for the new message
            await pollMessages();
            loadConversations(); // refresh list
        } catch (e) {
            alert('Failed to send message.');
        }
    }

    function handleInputKey(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    }

    // ─── File Handling ───
    function handleFileSelect(input) {
        const file = input.files[0];
        if (!file) return;
        if (file.size > 10 * 1024 * 1024) {
            alert('File too large. Maximum size is 10MB.');
            input.value = '';
            return;
        }
        selectedFile = file;
        document.getElementById('filePreviewName').textContent = file.name;
        document.getElementById('filePreview').classList.add('show');
    }

    function removeFile() {
        selectedFile = null;
        document.getElementById('fileInput').value = '';
        document.getElementById('filePreview').classList.remove('show');
    }

    // ─── Polling ───
    function startPolling() {
        stopPolling();
        pollTimer = setInterval(pollMessages, 3000);
    }

    function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
    }

    async function pollMessages() {
        if (!activeConvId) return;
        try {
            const res = await fetch(HANDLER + `?action=poll&conversation_id=${activeConvId}&after_id=${lastMessageId}`);
            const data = await res.json();
            if (data.messages && data.messages.length > 0) {
                const container = document.getElementById('chatMessages');
                // Remove "no messages" placeholder
                const placeholder = container.querySelector('div[style*="text-align:center"]');
                if (placeholder && container.children.length === 1) {
                    container.innerHTML = '';
                }
                data.messages.forEach(m => {
                    container.insertAdjacentHTML('beforeend', renderBubble(m));
                    lastMessageId = m.message_id;
                });
                container.scrollTop = container.scrollHeight;
            }
            // Update sidebar badge
            if (typeof data.total_unread !== 'undefined') {
                updateInboxBadge(data.total_unread);
            }
        } catch (e) { /* silent */ }
    }

    function updateInboxBadge(count) {
        const badge = document.getElementById('inboxBadge');
        if (badge) {
            badge.textContent = count;
            badge.style.display = count > 0 ? 'inline-block' : 'none';
        }
    }

    // ─── Three-dot actions ───
    function toggleDotsMenu() {
        document.getElementById('chatDotsDropdown').classList.toggle('show');
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.chat-dots-menu')) {
            document.getElementById('chatDotsDropdown')?.classList.remove('show');
        }
    });

    async function deleteConversation() {
        if (!confirm('Delete this conversation? It will be removed from your inbox.')) return;
        const formData = new FormData();
        formData.append('action', 'delete_conversation');
        formData.append('conversation_id', activeConvId);
        await fetch(HANDLER, { method: 'POST', body: formData });
        activeConvId = 0;
        document.getElementById('chatView').style.display = 'none';
        document.getElementById('chatEmpty').style.display = 'flex';
        stopPolling();
        loadConversations();
    }

    async function blockUser() {
        const isBlocked = BLOCKED_IDS.includes(activeOtherUserId);
        const action = isBlocked ? 'unblock_user' : 'block_user';
        const msg = isBlocked ? 'Unblock this user?' : 'Block this user? They won\'t be able to message you.';
        if (!confirm(msg)) return;

        const formData = new FormData();
        formData.append('action', action);
        formData.append('target_user_id', activeOtherUserId);
        await fetch(HANDLER, { method: 'POST', body: formData });

        if (isBlocked) {
            const idx = BLOCKED_IDS.indexOf(activeOtherUserId);
            if (idx > -1) BLOCKED_IDS.splice(idx, 1);
        } else {
            BLOCKED_IDS.push(activeOtherUserId);
        }

        document.getElementById('btnBlock').textContent = BLOCKED_IDS.includes(activeOtherUserId)
            ? '✅ Unblock user' : '🚫 Block user';
        document.getElementById('chatDotsDropdown').classList.remove('show');
    }

    async function disableMessaging() {
        if (!confirm('Conclude messaging with this client? They will no longer be able to message you.')) return;
        const formData = new FormData();
        formData.append('action', 'disable_messaging');
        formData.append('client_user_id', activeOtherUserId);
        await fetch(HANDLER, { method: 'POST', body: formData });
        document.getElementById('chatDotsDropdown').classList.remove('show');
        alert('Messaging concluded.');

        // Immediately reflect the concluded state in the UI.
        setConcludedState(true, CONCLUDED_REASON);
    }

    // ─── Helpers ───
    function formatTime(dateStr) {
        if (!dateStr) return '';
        const d = new Date(dateStr.replace(' ', 'T'));
        const now = new Date();
        const diffMs = now - d;
        const diffDays = Math.floor(diffMs / 86400000);
        if (diffDays === 0) {
            return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        } else if (diffDays === 1) {
            return 'Yesterday';
        } else if (diffDays < 7) {
            return d.toLocaleDateString([], { weekday: 'short' });
        } else {
            return d.toLocaleDateString([], { month: 'short', day: 'numeric' });
        }
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str || '';
        return div.innerHTML;
    }

    // ─── Find User for Messaging ───
    let searchTimeout;
    async function searchUsersForMessaging(query) {
        const resultsDiv = document.getElementById('findUserResults');
        
        if (!query || query.trim().length < 2) {
            resultsDiv.style.display = 'none';
            resultsDiv.innerHTML = '';
            return;
        }

        // Debounce search
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(async () => {
            try {
                const response = await fetch(HANDLER + '?action=search_users&q=' + encodeURIComponent(query));
                const data = await response.json();
                
                if (data.users && data.users.length > 0) {
                    let html = '<div style="border: 1px solid var(--border-soft); border-radius: 10px; background: var(--bg-card); overflow: hidden;">';
                    data.users.forEach(user => {
                        const canMessage = user.can_message;
                        const buttonClass = canMessage ? 'btn-message-user' : 'btn-message-user disabled';
                        const buttonClick = canMessage ? `startNewMessage(${user.user_id}, '${escapeHtml(user.display_name)}')` : 'alert("You cannot message this user")';
                        
                        html += `
                            <div style="padding: 10px 12px; border-bottom: 1px solid var(--border-soft); display: flex; align-items: center; justify-content: space-between; gap: 10px; background: var(--bg-card);">
                                <div style="flex: 1; min-width: 0;">
                                    <div style="font-weight: 700; font-size: 0.9rem; color: var(--text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        ${escapeHtml(user.display_name)}
                                    </div>
                                    <div style="font-size: 0.8rem; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        ${user.unique_user_id ? '@' + escapeHtml(user.unique_user_id) : '@' + escapeHtml(user.username)}
                                        ${user.user_type ? ' • ' + escapeHtml(user.user_type) : ''}
                                    </div>
                                </div>
                                <button 
                                    class="${buttonClass}" 
                                    onclick="${buttonClick}" 
                                    style="padding: 6px 12px; border-radius: 8px; border: none; background: ${canMessage ? 'var(--primary-color)' : 'var(--text-secondary)'}; color: white; cursor: ${canMessage ? 'pointer' : 'not-allowed'}; font-size: 0.8rem; font-weight: 700; white-space: nowrap; opacity: ${canMessage ? '1' : '0.5'};"
                                >
                                    Message
                                </button>
                            </div>
                        `;
                    });
                    html += '</div>';
                    resultsDiv.innerHTML = html;
                    resultsDiv.style.display = 'block';
                } else {
                    resultsDiv.innerHTML = '<div style="padding: 10px 12px; font-size: 0.9rem; color: var(--text-secondary); text-align: center; background: var(--bg-card); border: 1px solid var(--border-soft); border-radius: 10px;">No users found</div>';
                    resultsDiv.style.display = 'block';
                }
            } catch (err) {
                console.error('Search error:', err);
                resultsDiv.innerHTML = '<div style="padding: 10px 12px; color: red;">Search failed</div>';
                resultsDiv.style.display = 'block';
            }
        }, 300);
    }

    function startNewMessage(userId, userName) {
        // Clear search input
        document.getElementById('findUserInput').value = '';
        document.getElementById('findUserResults').style.display = 'none';
        
        // Start conversation with this user
        const url = window.location.pathname + '?user_id=' + userId;
        window.location.href = url;
    }

    // ─── Init ───
    loadConversations();
    // Periodically refresh conversation list
    setInterval(loadConversations, 15000);

    // Auto-open if active_conv was set
    <?php if ($active_conv > 0): ?>
    (async function() {
        // Wait for conversations to load then auto-open
        setTimeout(async () => {
            const res = await fetch(HANDLER + '?action=get_conversations');
            const data = await res.json();
            const conv = (data.conversations || []).find(c => c.conversation_id === <?php echo $active_conv; ?>);
            if (conv) {
                openConversation(conv.conversation_id, conv.other_user_id, conv.other_name, conv.other_avatar, conv.other_user_type);
            }
        }, 500);
    })();
    <?php endif; ?>
    </script>
</body>
</html>
