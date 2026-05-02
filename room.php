<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="theme-color" content="#000000">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>Room <?= htmlspecialchars($room_id) ?> — v2v</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/room.css">
</head>
<body>

<div class="drag-drop-overlay" id="dragDropOverlay"><i class="fas fa-lock" style="margin-right:12px;"></i>Drop encrypted file</div>
<div class="image-modal" id="imageModal" onclick="this.style.display='none'">
    <img id="modalImage" src="" style="max-width:95%;max-height:90dvh;border-radius:12px;" onclick="event.stopPropagation()">
</div>

<div class="voice-record-panel" id="voiceRecordPanel" style="display:none;">
    <div class="record-circle"><i class="fas fa-microphone"></i></div>
    <div id="visualizerWaves" style="display:flex;gap:3px;height:38px;margin-bottom:14px;align-items:center;"></div>
    <div id="voiceTimer" style="font-family:'Syne',sans-serif;font-size:38px;font-weight:700;color:var(--accent);">00:00</div>
    <div class="record-btns">
        <button class="record-btn record-btn-cancel" id="cancelVoiceRecord">Cancel</button>
        <button class="record-btn record-btn-send" id="sendVoiceRecord">Send</button>
    </div>
</div>

<div class="modal-base" id="nicknameModal" style="display:none;">
    <div class="modal-card">
        <h2>Your Name</h2>
        <div class="modal-label">Room <?= htmlspecialchars($room_id) ?> · E2EE Active</div>
        <input type="text" id="nicknameInput" class="modal-input"
            placeholder="Enter your name..." maxlength="30"
            autocomplete="off" autocorrect="off" spellcheck="false">
        <button type="button" id="joinButton" class="modal-btn">
            <i class="fas fa-lock" style="margin-right:8px;font-size:12px;"></i>Join Chat
        </button>
    </div>
</div>

<div style="display:none;height:100%;flex-direction:column;" id="chatInterface">
    <header class="room-header">
        <button class="icon-btn" onclick="window.location.href='index.php'">
            <i class="fas fa-arrow-left"></i>
        </button>
        <div class="room-center">
            <div class="room-id-badge">
                <div class="room-dot"></div>
                <?= htmlspecialchars($room_id) ?>
            </div>
            <div class="e2ee-indicator">
                <i class="fas fa-lock lock-flash" style="font-size:8px;"></i>
                AES-256-GCM
            </div>
            <div class="room-online"><span id="participantsNumber">0</span> online</div>
        </div>
        <button class="icon-btn" id="participantsButton"><i class="fas fa-users"></i></button>
    </header>

    <div class="chat-wrapper">
        <div class="upload-progress" id="uploadProgress">
            <div class="upload-progress-bar" id="uploadProgressBar"></div>
        </div>
        <div class="messages-container" id="messagesContainer">
            <div id="noMessages" style="text-align:center;color:var(--muted);margin-top:60px;font-size:14px;padding:20px;">
                <i class="fas fa-lock" style="color:var(--accent);font-size:28px;display:block;margin-bottom:12px;"></i>
                No messages yet.<br>Start the encrypted conversation.
            </div>
        </div>
        <div class="typing-indicator" id="typingIndicator">
            <span>Someone is typing</span>
            <div class="typing-dot"></div>
            <div class="typing-dot"></div>
            <div class="typing-dot"></div>
        </div>
        <button class="scroll-bottom" id="scrollBottom">
            <i class="fas fa-chevron-down" style="font-size:12px;"></i>
            <div class="new-msg-dot" id="newMsgDot"></div>
        </button>
    </div>

    <div class="input-area">
        <div id="filePreview" style="display:none;" class="file-preview-bar">
            <i class="fas fa-paperclip"></i> Encrypted file attached
            <button onclick="clearFilePreview()" style="background:none;border:none;color:var(--danger);cursor:pointer;margin-left:auto;touch-action:manipulation;">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="emoji-picker" id="emojiPicker"></div>
        <div class="input-container">
            <input type="file" id="fileInput" style="display:none;" accept="image/*,audio/*,video/*">
            <button class="icon-btn" id="attachButton"><i class="fas fa-plus" style="font-size:13px;"></i></button>
            <button class="icon-btn" id="toggleEmojiBtn"><i class="far fa-face-smile" style="font-size:15px;"></i></button>
            <div class="input-wrapper">
                <textarea id="messageInput" class="message-input"
                    placeholder="Encrypted message..." rows="1" disabled
                    autocomplete="off" autocorrect="off" spellcheck="false"></textarea>
                <button id="sendButton" class="send-button" disabled>
                    <i class="fas fa-arrow-up"></i>
                </button>
            </div>
            <button class="icon-btn" id="voiceRecordButton">
                <i class="fas fa-microphone" style="font-size:14px;"></i>
            </button>
        </div>
    </div>

    <div class="participants-sidebar" id="participantsSidebar">
        <div class="sidebar-header">
            <div class="sidebar-title">Participants</div>
            <button class="icon-btn" id="closeSidebar"><i class="fas fa-times"></i></button>
        </div>
        <button class="copy-btn" id="copySecureLink">
            <i class="fas fa-link"></i> Copy Secure Link
        </button>
        <button class="copy-btn" onclick="copyRoomId(this)" style="color:var(--muted);">
            <i class="fas fa-copy"></i> Copy Room ID
        </button>
        <div class="participants-label">Online</div>
        <div id="participantsList"></div>
    </div>
</div>

<script src="../assets/crypto.js"></script>
<script src="../assets/chat.js"></script>
<script>
const ROOM_ID = '<?= htmlspecialchars($room_id, ENT_QUOTES) ?>';
(async () => {
    const ok = await initKey();
    if (ok) await afterUnlock();
})();
</script>
</body>
</html>
