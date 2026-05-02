'use strict';

const VaultCrypto = {
    enc: new TextEncoder(),
    dec: new TextDecoder(),

    async importKey(b64) {
        const raw = Uint8Array.from(atob(b64), c => c.charCodeAt(0));
        return crypto.subtle.importKey('raw', raw, {name:'AES-GCM'}, false, ['encrypt','decrypt']);
    },

    genKey() {
        const a = new Uint8Array(32);
        crypto.getRandomValues(a);
        return btoa(String.fromCharCode(...a));
    },

    async encryptText(plain, keyB64) {
        const key = await this.importKey(keyB64);
        const iv  = crypto.getRandomValues(new Uint8Array(12));
        const buf = await crypto.subtle.encrypt({name:'AES-GCM', iv}, key, this.enc.encode(plain));
        return {
            payload: btoa(String.fromCharCode(...new Uint8Array(buf))),
            iv:      btoa(String.fromCharCode(...iv))
        };
    },

    async decryptText(payloadB64, ivB64, keyB64) {
        const key    = await this.importKey(keyB64);
        const iv     = Uint8Array.from(atob(ivB64),     c => c.charCodeAt(0));
        const cipher = Uint8Array.from(atob(payloadB64), c => c.charCodeAt(0));
        const buf    = await crypto.subtle.decrypt({name:'AES-GCM', iv}, key, cipher);
        return this.dec.decode(buf);
    },

    async encryptBuffer(buf, keyB64) {
        const key    = await this.importKey(keyB64);
        const iv     = crypto.getRandomValues(new Uint8Array(12));
        const cipher = await crypto.subtle.encrypt({name:'AES-GCM', iv}, key, buf);
        return { blob: new Blob([cipher]), iv: btoa(String.fromCharCode(...iv)) };
    },

    async decryptBuffer(buf, ivB64, keyB64) {
        const key = await this.importKey(keyB64);
        const iv  = Uint8Array.from(atob(ivB64), c => c.charCodeAt(0));
        return crypto.subtle.decrypt({name:'AES-GCM', iv}, key, buf);
    }
};

const MAX_RECORDING_TIME = 120;
const TYPING_TIMEOUT    = 3000;

let roomKey           = '';
let currentNickname   = localStorage.getItem('chat_nickname') || '';
let lastMessageId     = 0;
let displayedIds      = new Set();
let currentFile       = null;
let isScrolledToBottom = true;
let mediaRec = null, audioCh = [], recTimer = null, recStart = null;
let audioCtx = null, analyser = null, drawId = null;
let typingTimer = null, isTyping = false;
let myClientId        = '';

async function deriveKeyFromPIN(pin) {
    const hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(pin + "_v2v_secret_salt"));
    return btoa(String.fromCharCode(...new Uint8Array(hash)));
}

async function initKey() {
    roomKey = await deriveKeyFromPIN(ROOM_ID);
    return true;
}
