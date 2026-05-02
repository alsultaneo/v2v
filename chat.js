'use strict';

document.getElementById('joinButton').onclick = joinChat;
document.getElementById('nicknameInput').addEventListener('keypress', e => {
    if (e.key === 'Enter') joinChat();
});

async function joinChat() {
    const name = document.getElementById('nicknameInput').value.trim();
    if (!name || !roomKey) return;
    currentNickname = name;
    localStorage.setItem('chat_nickname', name);

    const enc = await VaultCrypto.encryptText(name, roomKey);
    await fetch(`index.php?api=1&action=add_participant&room=${ROOM_ID}`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({payload: enc.payload, iv: enc.iv})
    }).catch(() => {});

    document.getElementById('nicknameModal').style.display = 'none';
    document.getElementById('chatInterface').style.display = 'flex';
    document.getElementById('messageInput').disabled = false;

    await loadHistory();
    pollMessages();
    updateParticipants();
    startPing();
    setTimeout(() => document.getElementById('messageInput').focus(), 350);
}

async function afterUnlock() {
    myClientId = sessionStorage.getItem('cid_' + ROOM_ID);
    if (!myClientId) {
        myClientId = Array.from(crypto.getRandomValues(new Uint8Array(8))).map(b => b.toString(16).padStart(2,'0')).join('');
        sessionStorage.setItem('cid_' + ROOM_ID, myClientId);
    }
    if (currentNickname) {
        document.getElementById('nicknameInput').value = currentNickname;
        await joinChat();
    } else {
        document.getElementById('nicknameModal').style.display = 'flex';
        setTimeout(() => document.getElementById('nicknameInput').focus(), 300);
    }
}

const emojis = ['😀','😂','🥰','😎','🤔','😡','🤯','🥳','😭','👍','❤️','🔥','🎉','💯','👀','💀','🤡','✊'];
const emojiPicker = document.getElementById('emojiPicker');
emojis.forEach(e => {
    const s = document.createElement('span');
    s.className = 'emoji-item';
    s.textContent = e;
    s.addEventListener('touchend', ev => { ev.preventDefault(); sendEmoji(e); }, {passive: false});
    s.onclick = () => sendEmoji(e);
    emojiPicker.appendChild(s);
});

async function sendEmoji(e) {
    if (!roomKey) return;
    const pl  = JSON.stringify({nickname: currentNickname, type: 'emoji', emoji: e});
    const enc = await VaultCrypto.encryptText(pl, roomKey);
    fetch(`index.php?api=1&action=send_message&room=${ROOM_ID}`, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({payload: enc.payload, iv: enc.iv, type: 'emoji', client_id: myClientId})
    }).catch(() => {});
    emojiPicker.classList.remove('show');
}

document.getElementById('toggleEmojiBtn').onclick = () => emojiPicker.classList.toggle('show');

async function loadHistory() {
    try {
        const res  = await fetch(`index.php?api=1&action=get_history&room=${ROOM_ID}`);
        const msgs = await res.json();
        if (msgs.length > 0) document.getElementById('noMessages').style.display = 'none';
        for (const m of msgs) {
            if (!displayedIds.has(m.id)) {
                await renderMessage(m, false);
                displayedIds.add(m.id);
                lastMessageId = Math.max(lastMessageId, m.id);
            }
        }
        scrollToBottomInstantly();
    } catch(e) { console.error(e); }
}

async function pollMessages() {
    try {
        const res = await fetch(`index.php?api=1&action=get_messages&room=${ROOM_ID}&last_id=${lastMessageId}`);
        if (res.ok) {
            const msgs = await res.json();
            let hasOther = false;
            if (msgs.length > 0) document.getElementById('noMessages').style.display = 'none';
            for (const m of msgs) {
                if (!displayedIds.has(m.id)) {
                    await renderMessage(m, true);
                    displayedIds.add(m.id);
                    lastMessageId = Math.max(lastMessageId, m.id);
                    const plain = await VaultCrypto.decryptText(m.payload, m.iv, roomKey).catch(() => null);
                    if (plain) {
                        try {
                            const parsed = JSON.parse(plain);
                            if (parsed.nickname !== currentNickname && parsed.type !== 'audio') {
                                hasOther = true;
                            }
                        } catch(e) {}
                    }
                }
            }
            if (hasOther) {
                playNotificationSound();
                if (!isScrolledToBottom) {
                    document.getElementById('scrollBottom').classList.add('show');
                    document.getElementById('newMsgDot').style.display = 'block';
                }
            }
            if (isScrolledToBottom) scrollToBottomInstantly();
            updateParticipants();
        }
    } catch(e) { await new Promise(r => setTimeout(r, 2000)); }
    setTimeout(pollMessages, 600);
}

function startPing() {
    setInterval(() => {
        fetch(`index.php?api=1&action=ping&room=${ROOM_ID}`, {method: 'POST'}).catch(() => {});
    }, 30000);
}

document.getElementById('sendButton').onclick = sendMessage;
document.getElementById('messageInput').addEventListener('keydown', e => {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMessage(); return; }
    if (!isTyping) isTyping = true;
    clearTimeout(typingTimer);
    typingTimer = setTimeout(() => { isTyping = false; }, TYPING_TIMEOUT);
});
document.getElementById('messageInput').addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    document.getElementById('sendButton').disabled = !(this.value.trim() || currentFile);
});

async function sendMessage() {
    const text = document.getElementById('messageInput').value.trim();
    if ((!text && !currentFile) || !roomKey) return;

    document.getElementById('messageInput').value = '';
    document.getElementById('messageInput').style.height = 'auto';
    document.getElementById('sendButton').disabled = true;

    const payloadObj = {nickname: currentNickname, type: 'text', text};

    if (currentFile) {
        const ab      = await currentFile.arrayBuffer();
        const encFile = await VaultCrypto.encryptBuffer(ab, roomKey);
        const fd = new FormData();
        fd.append('file', encFile.blob, 'data.enc');
        showProgress(20);
        const up     = await fetch(`index.php?api=1&action=upload_file&room=${ROOM_ID}`, {method:'POST', body:fd});
        const upData = await up.json();
        showProgress(65);
        if (!upData.success) { alert('Upload failed'); clearFilePreview(); return; }
        payloadObj.type      = currentFile.type.startsWith('audio') ? 'audio' : 'image';
        payloadObj.file_type = currentFile.type;
        const enc  = await VaultCrypto.encryptText(JSON.stringify(payloadObj), roomKey);
        const body = {payload: enc.payload, iv: enc.iv, type: payloadObj.type,
                      file: upData.file_id, file_iv: encFile.iv, client_id: myClientId};
        await fetch(`index.php?api=1&action=send_message&room=${ROOM_ID}`, {
            method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(body)
        });
        showProgress(100);
        setTimeout(() => hideProgress(), 500);
        clearFilePreview();
    } else {
        const enc = await VaultCrypto.encryptText(JSON.stringify(payloadObj), roomKey);
        await fetch(`index.php?api=1&action=send_message&room=${ROOM_ID}`, {
            method:'POST', headers:{'Content-Type':'application/json'},
            body: JSON.stringify({payload: enc.payload, iv: enc.iv, type: 'text', client_id: myClientId})
        });
        clearFilePreview();
    }
    scrollToBottomInstantly();
}

function showProgress(pct) {
    document.getElementById('uploadProgress').style.display = 'block';
    document.getElementById('uploadProgressBar').style.width = pct + '%';
}
function hideProgress() {
    document.getElementById('uploadProgress').style.display = 'none';
    document.getElementById('uploadProgressBar').style.width = '0';
}

const dropOverlay = document.getElementById('dragDropOverlay');
document.addEventListener('dragover', e => { e.preventDefault(); dropOverlay.classList.add('active'); });
document.addEventListener('dragleave', e => { if (!dropOverlay.contains(e.relatedTarget)) dropOverlay.classList.remove('active'); });
document.addEventListener('drop', async e => {
    e.preventDefault(); dropOverlay.classList.remove('active');
    const f = e.dataTransfer.files[0]; if (f) await handleFile(f);
});
document.getElementById('messageInput').addEventListener('paste', async e => {
    for (const item of e.clipboardData.items) {
        if (item.kind === 'file') { e.preventDefault(); await handleFile(item.getAsFile()); break; }
    }
});
document.getElementById('attachButton').onclick = () => document.getElementById('fileInput').click();
document.getElementById('fileInput').onchange = async e => { if (e.target.files[0]) await handleFile(e.target.files[0]); };

async function handleFile(file) {
    if (!roomKey) return;
    currentFile = file;
    document.getElementById('filePreview').style.display = 'flex';
    document.getElementById('sendButton').disabled = false;
}
window.clearFilePreview = () => {
    document.getElementById('fileInput').value = '';
    currentFile = null;
    document.getElementById('filePreview').style.display = 'none';
    document.getElementById('sendButton').disabled = !document.getElementById('messageInput').value.trim();
};

function generateWaveBarsHTML() {
    let h = '';
    for (let i = 0; i < 14; i++)
        h += `<div class="wave-bar" style="height:${Math.floor(Math.random()*14)+4}px"></div>`;
    return h;
}

async function renderMessage(m, isNew) {
    const container = document.getElementById('messagesContainer');
    const div       = document.createElement('div');
    const timeStr   = new Date(m.time * 1000).toLocaleTimeString('en-GB', {hour:'2-digit', minute:'2-digit'});

    let plain = null;
    try { plain = await VaultCrypto.decryptText(m.payload, m.iv, roomKey); } catch(e) {}

    if (!plain) {
        div.className = 'message message-other';
        div.innerHTML = `<div class="message-content"><span class="decrypt-placeholder"><i class="fas fa-lock"></i> encrypted</span></div>`;
        container.appendChild(div);
        return;
    }

    let obj = {};
    try { obj = JSON.parse(plain); } catch(e) { obj = {type:'text', text: plain, nickname:'?'}; }

    const isOwn   = obj.nickname === currentNickname;
    const isMyMsg = isOwn || (m.client_id && m.client_id === myClientId);
    div.className = `message ${isOwn ? 'message-user' : 'message-other'}${obj.type === 'emoji' ? ' message-emoji' : ''}`;

    if (obj.type === 'emoji') {
        div.innerHTML = `<div class="message-sender">${escapeHtml(obj.nickname)}</div>
            <div class="message-content" style="position:relative;">
                ${escapeHtml(obj.emoji || '')}
                <div class="message-time">${timeStr}</div>
                ${isMyMsg ? `<button class="msg-delete-btn" data-mid="${m.id}" title="Delete"><i class="fas fa-times"></i></button>` : ''}
            </div>`;
        container.appendChild(div);
        return;
    }

    if (obj.type === 'image') {
        div.innerHTML = `<div class="message-sender">${escapeHtml(obj.nickname)}</div>
            <div class="message-content message-image" style="position:relative;">
                <img id="img_${m.id}" src="" style="opacity:0;" alt="image">
                ${obj.text ? `<div class="message-content" style="margin-top:4px;">${escapeHtml(obj.text)}</div>` : ''}
                <div class="message-time">${timeStr}</div>
                ${isMyMsg ? `<button class="msg-delete-btn" data-mid="${m.id}" title="Delete"><i class="fas fa-times"></i></button>` : ''}
            </div>`;
        container.appendChild(div);
        if (m.file && m.file_iv) {
            fetch('uploads/' + m.file).then(r => r.arrayBuffer()).then(async ab => {
                const plainBuf = await VaultCrypto.decryptBuffer(ab, m.file_iv, roomKey);
                const blob = new Blob([plainBuf], {type: obj.file_type || 'image/jpeg'});
                const url  = URL.createObjectURL(blob);
                const img  = document.getElementById('img_' + m.id);
                if (img) {
                    img.src = url;
                    img.style.opacity = '1';
                    img.onclick = () => {
                        document.getElementById('modalImage').src = url;
                        document.getElementById('imageModal').style.display = 'flex';
                    };
                }
            }).catch(() => {});
        }
        return;

    } else if (obj.type === 'audio') {
        const durStr = m.duration ? `${Math.floor(m.duration/60)}:${(m.duration%60).toString().padStart(2,'0')}` : '0:00';
        div.innerHTML = `<div class="message-sender">${escapeHtml(obj.nickname)}</div>
            <div class="message-content" style="position:relative;">
                <div class="audio-player" id="aud_${m.id}">
                    <div class="audio-play-button"><i class="fas fa-play"></i></div>
                    <div class="audio-wave">${generateWaveBarsHTML()}</div>
                    <span style="font-size:11px;opacity:.65;min-width:28px;">${durStr}</span>
                </div>
                <div class="message-time">${timeStr}</div>
                ${isMyMsg ? `<button class="msg-delete-btn" data-mid="${m.id}" title="Delete"><i class="fas fa-times"></i></button>` : ''}
            </div>`;
        container.appendChild(div);
        const btn = document.getElementById('aud_' + m.id);
        if (btn) {
            const playFn = () => playEncryptedAudio(btn, m.file, m.file_iv, obj.file_type || 'audio/webm');
            btn.onclick = playFn;
            btn.addEventListener('touchend', e => { e.preventDefault(); playFn(); }, {passive: false});
        }
        if (isNew && !isOwn) {
            setTimeout(() => { const b = document.getElementById('aud_' + m.id); if (b) b.click(); }, 600);
        }
        return;

    } else {
        div.innerHTML = `<div class="message-sender">${escapeHtml(obj.nickname)}</div>
            <div class="message-content" style="position:relative;">
                ${escapeHtml(obj.text || '')}
                <div class="message-time">${timeStr}</div>
                ${isMyMsg ? `<button class="msg-delete-btn" data-mid="${m.id}" title="Delete"><i class="fas fa-times"></i></button>` : ''}
            </div>`;
        container.appendChild(div);
    }
}

let currAudio = null, currAudioUrl = null;

function playNotificationSound() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const playTone = (freq, startTime, duration, gain) => {
            const osc = ctx.createOscillator();
            const env = ctx.createGain();
            osc.connect(env);
            env.connect(ctx.destination);
            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, startTime);
            env.gain.setValueAtTime(0, startTime);
            env.gain.linearRampToValueAtTime(gain, startTime + 0.01);
            env.gain.exponentialRampToValueAtTime(0.001, startTime + duration);
            osc.start(startTime);
            osc.stop(startTime + duration);
        };
        playTone(880, ctx.currentTime, 0.18, 0.25);
        playTone(1100, ctx.currentTime + 0.12, 0.22, 0.18);
        setTimeout(() => ctx.close(), 600);
    } catch(e) {}
}

async function playEncryptedAudio(btn, fileId, fileIv, mime) {
    if (!fileId || !fileIv) return;
    const icon     = btn.querySelector('.audio-play-button i');
    const waveBars = btn.querySelectorAll('.wave-bar');

    if (currAudio && !currAudio.paused) {
        currAudio.pause();
        if (currAudioUrl) { URL.revokeObjectURL(currAudioUrl); currAudioUrl = null; }
        document.querySelectorAll('.audio-play-button i').forEach(i => i.className = 'fas fa-play');
        document.querySelectorAll('.wave-bar').forEach(b => b.style.height = '5px');
        if (currAudio.dataset.fid === fileId) { currAudio = null; return; }
    }

    try {
        const res     = await fetch('uploads/' + fileId);
        const ab      = await res.arrayBuffer();
        const plain   = await VaultCrypto.decryptBuffer(ab, fileIv, roomKey);
        const blob    = new Blob([plain], {type: mime});
        currAudioUrl  = URL.createObjectURL(blob);
        currAudio     = new Audio(currAudioUrl);
        currAudio.dataset.fid = fileId;
        icon.className = 'fas fa-pause';
        currAudio.addEventListener('timeupdate', () => {
            const pct = (currAudio.currentTime / (currAudio.duration || 1)) * 100;
            waveBars.forEach((b, i) => { b.style.height = i < (pct / 7) ? '18px' : '5px'; });
        });
        currAudio.play().catch(() => {});
        currAudio.onended = () => {
            icon.className = 'fas fa-play';
            waveBars.forEach(b => b.style.height = '5px');
            currAudio = null;
        };
    } catch(e) { console.error(e); }
}

document.getElementById('voiceRecordButton').onclick = startRecording;
document.getElementById('voiceRecordButton').addEventListener('touchend', e => {
    e.preventDefault(); startRecording();
}, {passive: false});

async function startRecording() {
    try {
        const stream = await navigator.mediaDevices.getUserMedia({audio: true});
        mediaRec = new MediaRecorder(stream);
        audioCh  = [];
        mediaRec.ondataavailable = e => { if (e.data.size > 0) audioCh.push(e.data); };
        mediaRec.onstop = () => {
            stream.getTracks().forEach(t => t.stop());
            if (drawId) cancelAnimationFrame(drawId);
            if (audioCtx) { audioCtx.close(); audioCtx = null; }
        };
        mediaRec.start();
        recStart = Date.now();
        document.getElementById('voiceRecordPanel').style.display = 'flex';

        audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        analyser = audioCtx.createAnalyser();
        audioCtx.createMediaStreamSource(stream).connect(analyser);
        const data = new Uint8Array(analyser.frequencyBinCount);
        document.getElementById('visualizerWaves').innerHTML =
            '<div class="wave-bar" style="width:4px;background:var(--accent);border-radius:2px;"></div>'.repeat(16);
        const bars = document.getElementById('visualizerWaves').querySelectorAll('.wave-bar');
        function draw() {
            analyser.getByteFrequencyData(data);
            bars.forEach((b, i) => { if (i < data.length/4) b.style.height = Math.max(5, data[i]/255*34+4) + 'px'; });
            drawId = requestAnimationFrame(draw);
        }
        draw();
        recTimer = setInterval(() => {
            const sec = Math.floor((Date.now() - recStart) / 1000);
            document.getElementById('voiceTimer').textContent =
                `${String(Math.floor(sec/60)).padStart(2,'0')}:${String(sec%60).padStart(2,'0')}`;
            if (sec >= MAX_RECORDING_TIME) {
                clearInterval(recTimer);
                if (mediaRec && mediaRec.state !== 'inactive') mediaRec.stop();
                document.getElementById('voiceRecordPanel').style.display = 'none';
            }
        }, 1000);
    } catch(e) { alert('Microphone access denied'); }
}

document.getElementById('cancelVoiceRecord').onclick = () => {
    clearInterval(recTimer);
    if (mediaRec && mediaRec.state !== 'inactive') mediaRec.stop();
    document.getElementById('voiceRecordPanel').style.display = 'none';
};

document.getElementById('sendVoiceRecord').onclick = async () => {
    clearInterval(recTimer);
    if (mediaRec && mediaRec.state !== 'inactive') mediaRec.stop();
    document.getElementById('voiceRecordPanel').style.display = 'none';
    await new Promise(r => setTimeout(r, 250));
    if (!audioCh.length || !roomKey) return;

    const blob    = new Blob(audioCh, {type: 'audio/webm'});
    const ab      = await blob.arrayBuffer();
    const encFile = await VaultCrypto.encryptBuffer(ab, roomKey);
    const fd = new FormData();
    fd.append('file', encFile.blob, 'voice.enc');
    showProgress(30);
    const up     = await fetch(`index.php?api=1&action=upload_file&room=${ROOM_ID}`, {method:'POST', body:fd});
    const upData = await up.json();
    showProgress(70);
    if (upData.success) {
        const dur = Math.floor((Date.now() - recStart) / 1000);
        const pl  = JSON.stringify({nickname: currentNickname, type: 'audio', file_type: 'audio/webm'});
        const enc = await VaultCrypto.encryptText(pl, roomKey);
        await fetch(`index.php?api=1&action=send_message&room=${ROOM_ID}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({payload: enc.payload, iv: enc.iv, type: 'audio', file: upData.file_id, file_iv: encFile.iv, duration: dur, client_id: myClientId})
        });
    }
    showProgress(100);
    setTimeout(hideProgress, 500);
    scrollToBottomInstantly();
};

document.getElementById('participantsButton').onclick = () => document.getElementById('participantsSidebar').classList.add('open');
document.getElementById('closeSidebar').onclick       = () => document.getElementById('participantsSidebar').classList.remove('open');

document.getElementById('copySecureLink').onclick = function() {
    const url = `${location.protocol}//${location.host}${location.pathname}?room=${ROOM_ID}#key=${encodeURIComponent(roomKey)}`;
    copyToClipboard(url);
    this.innerHTML = '<i class="fas fa-check"></i> Copied!';
    setTimeout(() => this.innerHTML = '<i class="fas fa-link"></i> Copy Secure Link', 2000);
};

window.copyRoomId = function(btn) {
    copyToClipboard(ROOM_ID);
    btn.innerHTML = '<i class="fas fa-check"></i> Copied!';
    setTimeout(() => btn.innerHTML = '<i class="fas fa-copy"></i> Copy Room ID', 2000);
};

function copyToClipboard(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).catch(() => fallbackCopy(text));
    } else {
        fallbackCopy(text);
    }
}
function fallbackCopy(text) {
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;';
    document.body.appendChild(ta);
    ta.focus(); ta.select();
    try { document.execCommand('copy'); } catch(e) {}
    document.body.removeChild(ta);
}

async function updateParticipants() {
    try {
        const res  = await fetch(`index.php?api=1&action=get_participants&room=${ROOM_ID}`);
        const list = await res.json();
        const cont = document.getElementById('participantsList');
        let count  = 0;
        cont.innerHTML = '';
        for (const p of list) {
            try {
                const nick = await VaultCrypto.decryptText(p.p, p.i, roomKey);
                count++;
                const item = document.createElement('div');
                item.className = 'participant-item';
                item.innerHTML = `<div class="participant-avatar">${escapeHtml(nick[0].toUpperCase())}</div>
                    <div style="font-weight:500;">${escapeHtml(nick)}</div>`;
                cont.appendChild(item);
            } catch(e) {}
        }
        document.getElementById('participantsNumber').textContent = count;
    } catch(e) {}
}

document.getElementById('messagesContainer').addEventListener('click', async e => {
    const btn = e.target.closest('.msg-delete-btn');
    if (!btn) return;
    const mid = parseInt(btn.dataset.mid);
    if (!mid || !confirm('Delete this message?')) return;
    try {
        const res = await fetch(`index.php?api=1&action=delete_message&room=${ROOM_ID}`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({message_id: mid, client_id: myClientId})
        });
        const data = await res.json();
        if (data.success) {
            const msgEl = btn.closest('.message');
            if (msgEl) {
                msgEl.style.transition = 'all .3s ease';
                msgEl.style.opacity = '0';
                msgEl.style.transform = 'translateX(20px)';
                setTimeout(() => msgEl.remove(), 300);
            }
            displayedIds.delete(mid);
        }
    } catch(e) {}
});

const msgsCont = document.getElementById('messagesContainer');
msgsCont.addEventListener('scroll', () => {
    const {scrollTop, scrollHeight, clientHeight} = msgsCont;
    isScrolledToBottom = scrollHeight - scrollTop - clientHeight < 60;
    document.getElementById('scrollBottom').classList.toggle('show', !isScrolledToBottom);
    if (isScrolledToBottom) document.getElementById('newMsgDot').style.display = 'none';
}, {passive: true});

document.getElementById('scrollBottom').onclick = scrollToBottomInstantly;

function scrollToBottomInstantly() {
    msgsCont.scrollTop = msgsCont.scrollHeight;
    isScrolledToBottom = true;
    document.getElementById('scrollBottom').classList.remove('show');
    document.getElementById('newMsgDot').style.display = 'none';
}

function escapeHtml(t) {
    const d = document.createElement('div');
    d.textContent = t;
    return d.innerHTML;
}

function fixViewport() {
    const vh = window.innerHeight * 0.01;
    document.documentElement.style.setProperty('--vh', `${vh}px`);
}
window.addEventListener('resize', fixViewport, {passive: true});
fixViewport();

document.getElementById('messageInput').addEventListener('focus', () => {
    setTimeout(scrollToBottomInstantly, 350);
});

document.querySelectorAll('button, .icon-btn, .msg-delete-btn, .emoji-item').forEach(el => {
    el.addEventListener('touchstart', () => {}, {passive: true});
});

document.addEventListener('contextmenu', e => {
    if (e.target.closest('.message-content, .audio-player, .message-image')) {
        e.preventDefault();
    }
}, {passive: false});
