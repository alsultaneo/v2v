<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="theme-color" content="#000000">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="description" content="v2v.site — Zero-knowledge encrypted private chat. AES-256-GCM. No registration. Auto-delete 24h.">
    <title>v2v — Encrypted Private Chat</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/main.css">
</head>
<body>
<div class="page">
    <nav>
        <div class="logo">v2v<span>.site</span></div>
        <div class="nav-badge"><i class="fas fa-shield-halved" style="font-size:10px;"></i> AES-256-GCM</div>
    </nav>

    <div class="hero">
        <div class="hero-tag">Shared-secret burner chat</div>
        <h1>Chat<span class="accent-line">without a trace.</span></h1>
        <p class="hero-desc">
            Create a private room in seconds. Messages encrypted in your browser —
            server sees only ciphertext. Voice, photos, text. Everything disappears in 24 hours.
        </p>

        <?php if (!empty($error)): ?>
        <div class="error-box" style="max-width:400px;width:100%;margin-bottom:18px;">
            <i class="fas fa-exclamation-triangle" style="margin-right:8px;"></i>
            <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <div class="action-card">
            <form method="post">
                <button type="submit" name="create_room" class="btn-primary">
                    <i class="fas fa-plus" style="margin-right:10px;"></i>Create Encrypted Room
                </button>
            </form>
            <div class="divider">or join</div>
            <form method="post">
                <input type="text" name="room_id" class="pin-input"
                    placeholder="· · · · · ·" maxlength="6"
                    inputmode="numeric" pattern="[0-9]*" required
                    autocomplete="off" autocorrect="off" spellcheck="false">
                <button type="submit" name="join_room" class="btn-secondary">Join by ID</button>
            </form>
        </div>
    </div>

    <div class="offer-banner">
        <div class="offer-text">
            <h3>Need a private chat for your team? 🚀</h3>
            <p>v2v for negotiations, deals and confidential discussions.<br>
            Zero knowledge · Auto-delete · Works without VPN</p>
        </div>
        <div class="offer-badge">Free · Forever</div>
    </div>

    <div class="features">
        <div class="feat"><i class="fas fa-user-secret"></i> Client-Side Encrypted</div>
        <div class="feat"><i class="fas fa-bolt"></i> Instant</div>
        <div class="feat"><i class="fas fa-microphone"></i> Voice</div>
        <div class="feat"><i class="fas fa-image"></i> Photos</div>
        <div class="feat"><i class="fas fa-trash-alt"></i> Auto-delete 24h</div>
        <div class="feat"><i class="fas fa-user-secret"></i> No registration</div>
    </div>

    <div class="eth-section">
        <div class="eth-card">
            <div class="eth-header">
                <div class="eth-icon">⟠</div>
                <div>
                    <div class="eth-title">Support the Project</div>
                    <div class="eth-sub">Donate via Ethereum — any amount helps</div>
                </div>
            </div>
            <div class="eth-address-wrap" id="ethAddressWrap" onclick="copyEth()">
                <div class="eth-addr-text" id="ethAddrText"><?= ETH_ADDRESS ?></div>
                <div class="eth-copy-btn" id="ethCopyBtn">
                    <i class="fas fa-copy" id="ethCopyIcon"></i>
                </div>
            </div>
            <div class="eth-hint">
                <i class="fas fa-hand-holding-heart"></i>
                Tap the address to copy · ERC-20 / ETH network
            </div>
        </div>
    </div>

    <footer>
        <span>v2v.site &nbsp;·&nbsp; AES-256-GCM &nbsp;·&nbsp; Zero-knowledge &nbsp;·&nbsp; </span>
        <a href="index.php?api=1&action=api_schema" target="_blank">API</a>
    </footer>
</div>

<div class="toast" id="toast">✓ Address copied!</div>

<script>
    const pinInput = document.querySelector('.pin-input');
    pinInput.addEventListener('input', function() {
        this.value = this.value.replace(/\D/g, '').slice(0, 6);
        if (this.value.length === 6) {
            this.closest('form').querySelector('button[type="submit"]').focus();
        }
    });
    pinInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && this.value.length === 6) {
            this.closest('form').submit();
        }
    });

    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function(e) {
            const btn = form.querySelector('button[type="submit"]');
            if (btn && !btn.name) return;
            if (btn && btn.name && !form.querySelector('input[name="' + btn.name + '"]')) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = btn.name;
                hidden.value = '1';
                form.appendChild(hidden);
            }
        });
    });

    const joinBtn = document.querySelector('button[name="join_room"]');
    if (joinBtn) {
        joinBtn.addEventListener('touchstart', function(){}, {passive: true});
    }

    function copyEth() {
        const addr = '<?= ETH_ADDRESS ?>';
        const btn  = document.getElementById('ethCopyBtn');
        const icon = document.getElementById('ethCopyIcon');

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(addr).then(() => showCopied(btn, icon));
        } else {
            const ta = document.createElement('textarea');
            ta.value = addr;
            ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;';
            document.body.appendChild(ta);
            ta.focus(); ta.select();
            try { document.execCommand('copy'); showCopied(btn, icon); } catch(e){}
            document.body.removeChild(ta);
        }
    }

    function showCopied(btn, icon) {
        btn.classList.add('copied');
        icon.className = 'fas fa-check';
        showToast('✓ Address copied!');
        setTimeout(() => {
            btn.classList.remove('copied');
            icon.className = 'fas fa-copy';
        }, 2500);
    }

    function showToast(msg) {
        const t = document.getElementById('toast');
        t.textContent = msg;
        t.classList.add('show');
        setTimeout(() => t.classList.remove('show'), 2500);
    }
</script>
</body>
</html>
