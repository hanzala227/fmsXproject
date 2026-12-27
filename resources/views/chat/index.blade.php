<x-layout>
<style>
    .chat-shell { display:flex; height:calc(100vh - 120px); min-height:520px; background:#fff; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden; box-shadow:0 8px 24px rgba(15,23,42,.06); }
    .chat-left { width:380px; min-width:300px; display:flex; flex-direction:column; border-right:1px solid #e2e8f0; background:#f8fafc; }
    .chat-left-header { background:linear-gradient(135deg,#405189,#4b77be); color:#fff; padding:16px 18px; display:flex; align-items:center; justify-content:space-between; }
    .chat-left-header h3 { margin:0; font-size:17px; font-weight:700; letter-spacing:.2px; }
    .chat-tabs { display:flex; background:#f8fafc; border-bottom:1px solid #e2e8f0; }
    .chat-tab { flex:1; padding:11px; text-align:center; font-size:12px; font-weight:600; cursor:pointer; color:#64748b; transition:all .15s; }
    .chat-tab.active { color:#405189; border-bottom:2px solid #405189; background:#fff; }
    .chat-search { padding:10px 12px; background:#f8fafc; }
    .chat-search input { width:100%; border:1px solid #e2e8f0; border-radius:10px; padding:9px 14px; font-size:13px; background:#fff; transition:border .15s; }
    .chat-search input:focus { outline:none; border-color:#4b77be; box-shadow:0 0 0 3px rgba(75,119,190,.15); }
    .chat-list { flex:1; overflow:auto; background:#fff; }
    .chat-item { display:flex; align-items:center; gap:12px; padding:12px 16px; cursor:pointer; border-bottom:1px solid #f1f5f9; transition:background .12s; }
    .chat-item:hover { background:#f1f5f9; }
    .chat-item.active { background:#eef2ff; }
    .chat-avatar { width:48px; height:48px; border-radius:50%; background:linear-gradient(135deg,#405189,#4b77be); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:17px; flex-shrink:0; box-shadow:0 2px 6px rgba(64,81,137,.25); }
    .chat-item-body { flex:1; min-width:0; }
    .chat-item-top { display:flex; justify-content:space-between; align-items:center; }
    .chat-item-name { font-weight:600; font-size:14px; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .chat-item-time { font-size:11px; color:#94a3b8; }
    .chat-item-last { font-size:12px; color:#64748b; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-top:3px; }
    .chat-contact-item { display:flex; align-items:center; gap:12px; padding:12px 16px; cursor:pointer; border-bottom:1px solid #f1f5f9; transition:background .12s; }
    .chat-contact-item:hover { background:#f1f5f9; }
    .chat-add { padding:14px 16px; background:#fff; border-top:1px solid #e2e8f0; }
    .chat-add input { width:100%; border:1px solid #e2e8f0; border-radius:10px; padding:9px 12px; font-size:13px; margin-bottom:8px; }
    .chat-add input:focus { outline:none; border-color:#4b77be; box-shadow:0 0 0 3px rgba(75,119,190,.15); }
    .chat-add-results { max-height:180px; overflow:auto; }
    .chat-add-result { padding:10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:6px; cursor:pointer; font-size:12px; transition:background .12s; }
    .chat-add-result:hover { background:#f1f5f9; }
    .chat-right { flex:1; display:flex; flex-direction:column; background:#f1f5f9; }
    .chat-right-header { background:linear-gradient(135deg,#405189,#4b77be); color:#fff; padding:16px 22px; display:flex; align-items:center; gap:14px; box-shadow:0 2px 8px rgba(64,81,137,.2); }
    .chat-right-header .name { font-weight:700; font-size:17px; }
    .chat-right-header .status { font-size:12px; opacity:.85; }
    .chat-messages { flex:1; overflow:auto; padding:24px 70px; background:#f1f5f9; }
    .chat-bubble-row { display:flex; margin-bottom:10px; }
    .chat-bubble-row.me { justify-content:flex-end; }
    .chat-bubble { max-width:62%; padding:10px 14px; border-radius:16px; font-size:13.5px; line-height:1.45; box-shadow:0 1px 2px rgba(15,23,42,.08); position:relative; }
    .chat-bubble.me { background:linear-gradient(135deg,#4b77be,#405189); color:#fff; border-bottom-right-radius:4px; }
    .chat-bubble.them { background:#fff; color:#0f172a; border-bottom-left-radius:4px; }
    .chat-bubble-meta { font-size:10px; opacity:.75; margin-top:5px; text-align:right; }
    .chat-input-bar { background:#fff; padding:12px 20px; display:flex; align-items:center; gap:10px; border-top:1px solid #e2e8f0; }
    .chat-input-bar input { flex:1; border:1px solid #e2e8f0; border-radius:22px; padding:11px 18px; font-size:14px; background:#f8fafc; transition:border .15s; }
    .chat-input-bar input:focus { outline:none; border-color:#4b77be; background:#fff; box-shadow:0 0 0 3px rgba(75,119,190,.15); }
    .chat-send-btn { background:linear-gradient(135deg,#405189,#4b77be); color:#fff; border:none; border-radius:50%; width:44px; height:44px; cursor:pointer; display:flex; align-items:center; justify-content:center; box-shadow:0 4px 10px rgba(64,81,137,.3); transition:transform .12s; }
    .chat-send-btn:hover { transform:scale(1.05); }
    .chat-empty { flex:1; display:flex; flex-direction:column; align-items:center; justify-content:center; color:#94a3b8; font-size:14px; gap:8px; }
    .chat-empty i { font-size:52px; color:#405189; opacity:.25; }
    .chat-welcome { text-align:center; margin-top:50px; color:#94a3b8; }
    .chat-welcome i { font-size:56px; color:#405189; opacity:.2; }
    .typing-indicator { display:flex; align-items:center; gap:8px; padding:6px 22px 4px; color:#64748b; font-size:12px; }
    .typing-dots { display:flex; gap:4px; }
    .typing-dot { width:7px; height:7px; border-radius:50%; background:#94a3b8; animation: typingBounce 1.2s infinite; }
    .typing-dot:nth-child(2) { animation-delay:.2s; }
    .typing-dot:nth-child(3) { animation-delay:.4s; }
    @keyframes typingBounce { 0%,60%,100% { transform:translateY(0); } 30% { transform:translateY(-5px); } }
    @media (max-width:768px) {
        .chat-shell { flex-direction:column; height:calc(100vh - 80px); }
        .chat-left { width:100%; min-width:0; height:40%; }
        .chat-right { height:60%; }
        .chat-messages { padding:16px 14px; }
    }
</style>

<div class="page-content" style="padding:10px;">
    <div class="chat-shell" x-data="chatPage()" x-init="loadConversations(); loadContacts(); setInterval(()=>{ loadConversations(); }, 10000);">
        <div class="chat-left">
            <div class="chat-left-header">
                <h3>Chats</h3>
                <i class="fa fa-ellipsis-v"></i>
            </div>
            <div class="chat-tabs">
                <div class="chat-tab" :class="leftView === 'chats' ? 'active' : ''" @click="leftView = 'chats'">Chats</div>
                <div class="chat-tab" :class="leftView === 'contacts' ? 'active' : ''" @click="leftView = 'contacts'">Contacts</div>
            </div>

            <div x-show="leftView === 'chats'">
                <div class="chat-search">
                    <input type="text" placeholder="Search chats" x-model="chatFilter">
                </div>
                <div class="chat-list">
                    <template x-if="filteredConversations().length === 0">
                        <div style="padding:24px 16px; text-align:center; color:#94a3b8; font-size:12px;">No chats yet. Open Contacts to start one.</div>
                    </template>
                    <template x-for="c in filteredConversations()" :key="c.id">
                        <div class="chat-item" :class="activeConversation && activeConversation.id === c.id ? 'active' : ''" @click="openConversation(c)">
                            <div class="chat-avatar" x-text="conversationInitial(c)"></div>
                            <div class="chat-item-body">
                                <div class="chat-item-top">
                                    <div class="chat-item-name" x-text="conversationName(c)"></div>
                                    <div class="chat-item-time" x-text="c.last_message ? formatTime(c.last_message.created_at) : ''"></div>
                                </div>
                                <div class="chat-item-last" x-text="c.last_message ? c.last_message.body : 'No messages yet'"></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div x-show="leftView === 'contacts'">
                <div class="chat-search">
                    <input type="text" placeholder="Search added contacts" x-model="contactFilter">
                </div>
                <div class="chat-list">
                    <template x-if="filteredContacts().length === 0">
                        <div style="padding:24px 16px; text-align:center; color:#94a3b8; font-size:12px;">No contacts yet. Add one by email below.</div>
                    </template>
                    <template x-for="ct in filteredContacts()" :key="ct.id">
                        <div class="chat-contact-item" @click="startChatWithContact(ct)">
                            <div class="chat-avatar" x-text="(ct.contact ? ct.contact.name : '?').charAt(0).toUpperCase()"></div>
                            <div class="chat-item-body">
                                <div class="chat-item-name" x-text="ct.contact ? ct.contact.name : 'Unknown'"></div>
                                <div class="chat-item-last" x-text="ct.contact ? ct.contact.email : ''"></div>
                            </div>
                        </div>
                    </template>
                </div>
                <div class="chat-add">
                    <div style="font-size:11px; font-weight:600; color:#405189; margin-bottom:6px;">Add contact by email</div>
                    <input type="text" placeholder="Search user by email or name" x-model="searchEmail" @input.debounce.300ms="searchUsers()">
                    <div class="chat-add-results">
                        <template x-for="u in searchResults" :key="u.id">
                            <div class="chat-add-result" @click="addContact(u.id)">
                                <div style="font-weight:600;" x-text="u.name"></div>
                                <div style="color:#999; font-size:10px;" x-text="u.email"></div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <div class="chat-right">
            <template x-if="!activeConversation">
                <div class="chat-empty">
                    <div class="chat-welcome">
                        <i class="fa fa-comments"></i>
                        <div style="margin-top:12px; font-size:16px; font-weight:600; color:#405189;">FreightX Chat</div>
                        <div style="margin-top:4px; font-size:13px;">Select a chat or contact to start messaging</div>
                    </div>
                </div>
            </template>
            <template x-if="activeConversation">
                <div style="display:flex; flex-direction:column; height:100%;">
                    <div class="chat-right-header">
                        <div class="chat-avatar" style="width:40px; height:40px; font-size:14px;" x-text="conversationInitial(activeConversation)"></div>
                        <div>
                            <div class="name" x-text="conversationName(activeConversation)"></div>
                            <div class="status" x-text="conversationStatus(activeConversation)"></div>
                        </div>
                        <div style="margin-left:auto;">
                            <input type="text" placeholder="Search messages" x-model="messageSearch" style="border:none; border-radius:16px; padding:7px 14px; font-size:12px; width:180px; background:#fff; color:#111;">
                        </div>
                    </div>
                    <div class="chat-messages" x-ref="messagesBox">
                        <template x-for="(m, idx) in filteredMessages()" :key="m.id">
                            <div>
                                <div x-show="idx === 0 || formatDate(m.created_at) !== formatDate(messages[idx-1].created_at)" style="text-align:center; margin:12px 0;">
                                    <span style="background:#fff; color:#666; font-size:11px; padding:4px 12px; border-radius:12px; box-shadow:0 1px 2px rgba(0,0,0,.06);" x-text="formatDate(m.created_at)"></span>
                                </div>
                                <div class="chat-bubble-row" :class="isMine(m) ? 'me' : ''">
                                    <div class="chat-bubble" :class="isMine(m) ? 'me' : 'them'">
                                        <div x-text="m.body"></div>
                                        <div class="chat-bubble-meta" x-text="formatTime(m.created_at)"></div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                    <div class="typing-indicator" x-show="typingUsers.length">
                        <div class="typing-dots"><span class="typing-dot"></span><span class="typing-dot"></span><span class="typing-dot"></span></div>
                        <span x-text="typingUsers.join(', ') + ' is typing...' "></span>
                    </div>
                                        <div class="chat-input-bar">
                        <input type="text" x-model="newMessage" placeholder="Type a message" @keydown.enter.prevent="sendMessage()" @input.debounce.300ms="notifyTyping()">
                        <button class="chat-send-btn" @click="sendMessage()"><i class="fa fa-paper-plane"></i></button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>

<script>
    function chatPage() {
        return {
            conversations: [],
            messages: [],
            contacts: [],
            activeConversation: null,
            pollTimer: null,
            typingUsers: [],
            typingPollTimer: null,
            newMessage: '',
            messageSearch: '',
            searchEmail: '',
            searchResults: [],
            chatFilter: '',
            contactFilter: '',
            leftView: 'chats',
            currentUser: {{ auth()->id() ?? 'null' }},
            async loadConversations() {
                const res = await fetch('/chat/conversations', { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                this.conversations = data.data || [];
            },
            async loadContacts() {
                const res = await fetch('/chat/contacts', { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                this.contacts = data.data || [];
            },
            filteredConversations() {
                if (!this.chatFilter.trim()) return this.conversations;
                const q = this.chatFilter.toLowerCase();
                return this.conversations.filter(c => this.conversationName(c).toLowerCase().includes(q));
            },
            filteredContacts() {
                if (!this.contactFilter.trim()) return this.contacts;
                const q = this.contactFilter.toLowerCase();
                return this.contacts.filter(ct => ct.contact && (ct.contact.name.toLowerCase().includes(q) || ct.contact.email.toLowerCase().includes(q)));
            },
            filteredMessages() {
                if (!this.messageSearch.trim()) return this.messages;
                const q = this.messageSearch.toLowerCase();
                return this.messages.filter(m => (m.body || '').toLowerCase().includes(q));
            },
            async searchUsers() {
                if (!this.searchEmail.trim()) { this.searchResults = []; return; }
                const res = await fetch('/chat/users?search=' + encodeURIComponent(this.searchEmail), { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                this.searchResults = data.data || [];
            },
            conversationName(c) {
                if (c.title) return c.title;
                const other = (c.participants || []).find(p => p.user_id !== this.currentUser);
                return other && other.user ? other.user.name : ('Chat #' + c.id);
            },
            conversationStatus(c) {
                if (!c) return '';
                if (c.type === 'group') {
                    const n = (c.participants || []).length;
                    return n + (n === 1 ? ' member' : ' members');
                }
                const other = (c.participants || []).find(p => p.user_id !== this.currentUser);
                return other && other.user ? (other.user.email || 'Direct chat') : 'Direct chat';
            },
            conversationInitial(c) {
                const name = this.conversationName(c);
                return (name || '?').charAt(0).toUpperCase();
            },
            isMine(m) {
                return m.sender_id === this.currentUser;
            },
            formatDate(t) {
                if (!t) return '';
                try {
                    const d = new Date(t);
                    return d.toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' });
                } catch (e) { return t; }
            },
            formatTime(t) {
                if (!t) return '';
                try {
                    const d = new Date(t);
                    return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                } catch (e) { return t; }
            },
            async openConversation(c) {
                this.stopPolling();
                this.stopTypingPoll();
                this.activeConversation = c;
                const res = await fetch('/chat/conversations/' + c.id, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                this.messages = (data.data && data.data.messages) ? data.data.messages : [];
                this.$nextTick(() => { const box = this.$refs.messagesBox; if (box) box.scrollTop = box.scrollHeight; });
                this.startPolling();
                this.startTypingPoll();
            },
            async startChatWithContact(ct) {
                if (!ct.contact) return;
                await this.createConversation(ct.contact.id);
            },
            async addContact(userId) {
                const user = this.searchResults.find(u => u.id === userId);
                if (!user) return;
                const res = await fetch('/chat/contacts', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                    body: JSON.stringify({ email: user.email })
                });
                const data = await res.json();
                if (data.success) {
                    this.searchEmail = '';
                    this.searchResults = [];
                    await this.loadContacts();
                }
            },
            async createConversation(userId) {
                const res = await fetch('/chat/conversations', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                    body: JSON.stringify({ type: 'direct', user_ids: [userId] })
                });
                const data = await res.json();
                if (data.success) {
                    await this.loadConversations();
                    const conv = this.conversations.find(c => c.id === (data.data ? data.data.id : null));
                    if (conv) {
                        this.leftView = 'chats';
                        this.openConversation(conv);
                    }
                }
            },
            startPolling() {
                this.stopPolling();
                this.pollTimer = setInterval(() => { this.pollMessages(); }, 2000);
            },
            stopPolling() {
                if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
            },
            async pollMessages() {
                if (!this.activeConversation) return;
                const res = await fetch('/chat/conversations/' + this.activeConversation.id, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                const newMessages = (data.data && data.data.messages) ? data.data.messages : [];
                if (newMessages.length !== this.messages.length) {
                    const box = this.$refs.messagesBox;
                    const wasAtBottom = box ? (box.scrollTop + box.clientHeight >= box.scrollHeight - 40) : true;
                    this.messages = newMessages;
                    this.typingUsers = [];
                    this.$nextTick(() => { if (box && wasAtBottom) box.scrollTop = box.scrollHeight; });
                }
            },
            startTypingPoll() {
                this.stopTypingPoll();
                this.typingPollTimer = setInterval(() => { this.pollTyping(); }, 2000);
            },
            stopTypingPoll() {
                if (this.typingPollTimer) { clearInterval(this.typingPollTimer); this.typingPollTimer = null; }
            },
            async pollTyping() {
                if (!this.activeConversation) return;
                const res = await fetch('/chat/conversations/' + this.activeConversation.id + '/typing', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                this.typingUsers = data.data || [];
            },
            notifyTyping() {
                if (!this.activeConversation) return;
                fetch('/chat/conversations/' + this.activeConversation.id + '/typing', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') }
                });
            },
            async sendMessage() {
                if (!this.activeConversation || !this.newMessage.trim()) return;
                const res = await fetch('/chat/conversations/' + this.activeConversation.id + '/messages', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
                    body: JSON.stringify({ body: this.newMessage })
                });
                const data = await res.json();
                if (data.success) {
                    this.messages.push(data.data);
                    this.newMessage = '';
                    this.$nextTick(() => { const box = this.$refs.messagesBox; if (box) box.scrollTop = box.scrollHeight; });
                }
            }
        };
    }
</script>
</x-layout>