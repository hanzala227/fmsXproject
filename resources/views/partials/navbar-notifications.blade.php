<div class="relative flex items-center !overflow-visible" x-data="erpNotificationCenter()" x-init="init()">
    <!-- Bell Trigger Button -->
    <button type="button" 
            @click="open = !open; if(open && notifications.length === 0) fetchNotifications()"
            class="fx-bell-btn"
            :class="open ? 'fx-bell-active' : ''"
            title="Activity & Notifications">
        <i class="fa fa-bell-o" style="font-size: 14px;"></i>
        
        <!-- Live Red Unread Badge -->
        <span x-show="unreadCount > 0" 
              x-text="unreadCount > 99 ? '99+' : unreadCount"
              style="display: none;"
              class="fx-bell-badge">
        </span>
    </button>

    <!-- Dropdown Menu Panel -->
    <div x-show="open"
         @click.away="open = false"
         @keydown.escape.window="open = false"
         x-transition:enter="transition ease-out duration-150"
         x-transition:enter-start="opacity-0 translate-y-1"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-1"
         class="fx-notif-panel"
         style="display: none;"
         x-cloak>
        
        <!-- Header -->
        <div class="fx-notif-header">
            <div class="fx-notif-header-left">
                <span class="fx-notif-title">Notifications</span>
                <span x-show="unreadCount > 0" 
                      x-text="unreadCount + ' new'" 
                      class="fx-notif-badge-pill"></span>
            </div>
            <button type="button" 
                    @click="markAllRead()" 
                    x-show="unreadCount > 0"
                    class="fx-notif-mark-all-btn">
                <i class="fa fa-check" style="font-size: 11px;"></i> Mark all as read
            </button>
        </div>

        <!-- Filter Segmented Control Tabs -->
        <div class="fx-notif-segmented-bar">
            <button type="button" 
                    @click="activeTab = 'all'" 
                    class="fx-notif-tab"
                    :class="activeTab === 'all' ? 'is-active' : ''">
                <span>All</span>
                <span class="fx-notif-tab-badge" x-text="counts.all"></span>
            </button>
            <button type="button" 
                    @click="activeTab = 'shipments'" 
                    class="fx-notif-tab"
                    :class="activeTab === 'shipments' ? 'is-active' : ''">
                <span>Shipments</span>
                <span class="fx-notif-tab-badge" x-text="counts.shipments"></span>
            </button>
            <button type="button" 
                    @click="activeTab = 'approvals'" 
                    class="fx-notif-tab"
                    :class="activeTab === 'approvals' ? 'is-active' : ''">
                <span>Approvals</span>
                <span class="fx-notif-tab-badge" x-text="counts.approvals"></span>
            </button>
        </div>

        <!-- Notification Stream Body -->
        <div class="fx-notif-scroll-area">
            <!-- Loading State -->
            <div x-show="loading && notifications.length === 0" class="fx-notif-state-box">
                <i class="fa fa-circle-o-notch fa-spin" style="font-size: 20px; color: #3b82f6;"></i>
                <div style="font-size: 12px; margin-top: 8px; font-weight: 500; color: #64748b;">Loading notifications...</div>
            </div>

            <!-- Empty State -->
            <div x-show="!loading && filteredNotifications.length === 0" class="fx-notif-state-box">
                <div class="fx-notif-empty-circle">
                    <i class="fa fa-bell-slash-o" style="font-size: 16px; color: #94a3b8;"></i>
                </div>
                <div class="fx-notif-empty-title">All caught up!</div>
                <div class="fx-notif-empty-sub">No unread notifications in this category.</div>
            </div>

            <!-- Notification Items List -->
            <template x-for="item in filteredNotifications" :key="item.id">
                <div @click="markAsRead(item)"
                     class="fx-notif-row"
                     :class="!item.is_read ? 'is-unread' : 'is-read'">
                    
                    <!-- 1. Icon Squircle Avatar -->
                    <div class="fx-notif-icon-squircle"
                         :style="`background-color: ${item.icon_bg}; color: ${item.icon_color};`">
                        <i :class="`fa ${item.icon}`"></i>
                    </div>

                    <!-- 2. Middle Content Body -->
                    <div class="fx-notif-body">
                        <!-- Line 1: Category Tag + Ref # + Time -->
                        <div class="fx-notif-meta-line">
                            <div class="fx-notif-left-group">
                                <span class="fx-notif-category-chip"
                                      :style="`background-color: ${item.badge_bg || '#eff6ff'}; color: ${item.badge_color || '#1d4ed8'};`"
                                      x-text="item.type"></span>
                                <span class="fx-notif-ref-no" x-text="item.ref_no || item.title"></span>
                            </div>
                            <span class="fx-notif-time-ago" x-text="item.time_ago"></span>
                        </div>

                        <!-- Line 2: Descriptive Message / Route / Details -->
                        <div class="fx-notif-details" x-text="item.message"></div>

                        <!-- Line 3: Optional Status Pill -->
                        <template x-if="item.status_note">
                            <div class="fx-notif-status-line">
                                <span class="fx-notif-status-pill" x-text="item.status_note"></span>
                            </div>
                        </template>
                    </div>

                    <!-- 3. Unread Indicator Dot -->
                    <div class="fx-notif-dot-col">
                        <div x-show="!item.is_read" class="fx-notif-dot" title="Unread"></div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Footer -->
        <div class="fx-notif-footer">
            <a href="{{ route('accounting.invoices.index') }}" class="fx-notif-footer-link">
                <span>Accounting Hub</span>
                <i class="fa fa-arrow-right" style="font-size: 10px;"></i>
            </a>
            <button type="button" @click="fetchNotifications()" class="fx-notif-footer-refresh" title="Refresh">
                <i class="fa fa-refresh" :class="loading ? 'fa-spin' : ''" style="font-size: 11px;"></i>
                <span>Refresh</span>
            </button>
        </div>
    </div>
</div>

<style>
/* ==========================================================================
   ENTERPRISE FREIGHTX NOTIFICATION CENTER (Ultra-Reliable Scoped Styles)
   ========================================================================== */
.fx-bell-btn {
    width: 32px !important;
    height: 32px !important;
    border-radius: 50% !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    background: transparent !important;
    border: none !important;
    color: #64748b !important;
    position: relative !important;
    cursor: pointer !important;
    transition: all 0.15s ease !important;
    padding: 0 !important;
    outline: none !important;
}
.fx-bell-btn:hover {
    background: #f1f5f9 !important;
    color: #1e293b !important;
}
.fx-bell-btn.fx-bell-active {
    background: #eff6ff !important;
    color: #2563eb !important;
}
.fx-bell-badge {
    position: absolute !important;
    top: -1px !important;
    right: -2px !important;
    min-width: 16px !important;
    height: 16px !important;
    padding: 0 4px !important;
    background: #ef4444 !important;
    color: #ffffff !important;
    font-size: 10px !important;
    font-weight: 700 !important;
    line-height: 16px !important;
    border-radius: 9999px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    border: 1.5px solid #ffffff !important;
    box-shadow: 0 1px 3px rgba(0,0,0,0.2) !important;
}

/* Dropdown Container */
.fx-notif-panel {
    position: absolute !important;
    right: 0 !important;
    top: calc(100% + 8px) !important;
    width: 430px !important;
    max-width: calc(100vw - 20px) !important;
    background: #ffffff !important;
    border: 1px solid #e2e8f0 !important;
    border-radius: 14px !important;
    box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(15, 23, 42, 0.04), 0 0 0 1px rgba(15, 23, 42, 0.04) !important;
    z-index: 99999 !important;
    overflow: hidden !important;
    text-align: left !important;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
}

/* Header */
.fx-notif-header {
    background: #ffffff !important;
    padding: 14px 16px 10px 16px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    border-bottom: 1px solid #f8fafc !important;
}
.fx-notif-header-left {
    display: flex !important;
    align-items: center !important;
    gap: 8px !important;
}
.fx-notif-title {
    font-size: 14px !important;
    font-weight: 700 !important;
    color: #0f172a !important;
    letter-spacing: -0.2px !important;
}
.fx-notif-badge-pill {
    background: #eff6ff !important;
    color: #2563eb !important;
    font-size: 11px !important;
    font-weight: 700 !important;
    padding: 1.5px 7px !important;
    border-radius: 9999px !important;
    border: 1px solid #dbeafe !important;
}
.fx-notif-mark-all-btn {
    background: transparent !important;
    border: none !important;
    color: #2563eb !important;
    font-size: 12px !important;
    font-weight: 600 !important;
    cursor: pointer !important;
    display: inline-flex !important;
    align-items: center !important;
    gap: 4px !important;
    padding: 4px 6px !important;
    border-radius: 6px !important;
    transition: background 0.15s ease !important;
}
.fx-notif-mark-all-btn:hover {
    background: #eff6ff !important;
    text-decoration: underline !important;
}

/* Segmented Control Tabs */
.fx-notif-segmented-bar {
    background: #f1f5f9 !important;
    border-radius: 9px !important;
    padding: 3px !important;
    margin: 0 16px 10px 16px !important;
    display: flex !important;
    gap: 3px !important;
}
.fx-notif-tab {
    flex: 1 1 0% !important;
    border: none !important;
    background: transparent !important;
    padding: 5px 6px !important;
    border-radius: 7px !important;
    font-size: 12px !important;
    font-weight: 500 !important;
    color: #64748b !important;
    cursor: pointer !important;
    transition: all 0.15s ease !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 5px !important;
}
.fx-notif-tab:hover {
    color: #0f172a !important;
}
.fx-notif-tab.is-active {
    background: #ffffff !important;
    color: #0f172a !important;
    font-weight: 700 !important;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08), 0 1px 2px rgba(0,0,0,0.04) !important;
}
.fx-notif-tab-badge {
    font-size: 10px !important;
    font-weight: 700 !important;
    padding: 0.5px 5.5px !important;
    border-radius: 9999px !important;
    background: #e2e8f0 !important;
    color: #64748b !important;
}
.fx-notif-tab.is-active .fx-notif-tab-badge {
    background: #eff6ff !important;
    color: #2563eb !important;
}

/* Scroll Area */
.fx-notif-scroll-area {
    max-height: 380px !important;
    overflow-y: auto !important;
    background: #ffffff !important;
    overscroll-behavior: contain !important;
}
.fx-notif-scroll-area::-webkit-scrollbar {
    width: 5px !important;
}
.fx-notif-scroll-area::-webkit-scrollbar-track {
    background: #f8fafc !important;
}
.fx-notif-scroll-area::-webkit-scrollbar-thumb {
    background: #cbd5e1 !important;
    border-radius: 4px !important;
}

/* Empty / Loading States */
.fx-notif-state-box {
    padding: 36px 20px !important;
    text-align: center !important;
}
.fx-notif-empty-circle {
    width: 40px !important;
    height: 40px !important;
    border-radius: 50% !important;
    background: #f1f5f9 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    margin-bottom: 8px !important;
}
.fx-notif-empty-title {
    font-size: 13px !important;
    font-weight: 700 !important;
    color: #1e293b !important;
    margin-bottom: 2px !important;
}
.fx-notif-empty-sub {
    font-size: 11px !important;
    color: #94a3b8 !important;
}

/* Notification Row Item (Strict Flex Row) */
.fx-notif-row {
    display: flex !important;
    flex-direction: row !important;
    align-items: flex-start !important;
    gap: 12px !important;
    padding: 12px 16px !important;
    border-bottom: 1px solid #f1f5f9 !important;
    cursor: pointer !important;
    transition: background 0.12s ease !important;
    background: #ffffff !important;
    text-decoration: none !important;
    box-sizing: border-box !important;
    width: 100% !important;
}
.fx-notif-row:hover {
    background: #f8fafc !important;
}
.fx-notif-row.is-unread {
    background: #fbfdff !important;
}

/* 1. Icon Squircle Avatar */
.fx-notif-icon-squircle {
    width: 36px !important;
    height: 36px !important;
    min-width: 36px !important;
    border-radius: 9px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    font-size: 13px !important;
    flex-shrink: 0 !important;
    margin-top: 1px !important;
}

/* 2. Middle Content Body */
.fx-notif-body {
    flex: 1 1 0% !important;
    min-width: 0 !important;
}
.fx-notif-meta-line {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 8px !important;
    margin-bottom: 3px !important;
}
.fx-notif-left-group {
    display: flex !important;
    align-items: center !important;
    gap: 6px !important;
    overflow: hidden !important;
}
.fx-notif-category-chip {
    font-size: 9px !important;
    font-weight: 700 !important;
    text-transform: uppercase !important;
    letter-spacing: 0.4px !important;
    padding: 1.5px 5px !important;
    border-radius: 4px !important;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
}
.fx-notif-ref-no {
    font-size: 12px !important;
    font-weight: 700 !important;
    color: #0f172a !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
    white-space: nowrap !important;
}
.fx-notif-time-ago {
    font-size: 11px !important;
    color: #94a3b8 !important;
    font-weight: 500 !important;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
}
.fx-notif-details {
    font-size: 12px !important;
    color: #475569 !important;
    line-height: 1.4 !important;
    margin-bottom: 2px !important;
    display: -webkit-box !important;
    -webkit-line-clamp: 2 !important;
    -webkit-box-orient: vertical !important;
    overflow: hidden !important;
    word-break: break-word !important;
}
.fx-notif-status-line {
    margin-top: 3px !important;
}
.fx-notif-status-pill {
    display: inline-block !important;
    font-size: 10px !important;
    font-weight: 600 !important;
    color: #0369a1 !important;
    background: #f0f9ff !important;
    border: 1px solid #e0f2fe !important;
    padding: 1px 6px !important;
    border-radius: 9999px !important;
    line-height: 1.3 !important;
}

/* 3. Unread Dot */
.fx-notif-dot-col {
    width: 10px !important;
    min-width: 10px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding-top: 6px !important;
    flex-shrink: 0 !important;
}
.fx-notif-dot {
    width: 7px !important;
    height: 7px !important;
    border-radius: 50% !important;
    background: #2563eb !important;
    box-shadow: 0 0 0 2.5px rgba(37,99,235,0.2) !important;
}

/* Footer */
.fx-notif-footer {
    padding: 10px 16px !important;
    background: #f8fafc !important;
    border-top: 1px solid #e2e8f0 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    font-size: 11px !important;
}
.fx-notif-footer-link {
    font-weight: 600 !important;
    color: #2563eb !important;
    text-decoration: none !important;
    display: inline-flex !important;
    align-items: center !important;
    gap: 4px !important;
}
.fx-notif-footer-link:hover {
    text-decoration: underline !important;
}
.fx-notif-footer-refresh {
    background: transparent !important;
    border: none !important;
    color: #64748b !important;
    font-size: 11px !important;
    font-weight: 600 !important;
    cursor: pointer !important;
    display: inline-flex !important;
    align-items: center !important;
    gap: 4px !important;
}
.fx-notif-footer-refresh:hover {
    color: #0f172a !important;
}

/* Responsive Mobile Support (<= 640px) */
@media (max-width: 640px) {
    .fx-notif-panel {
        position: fixed !important;
        top: 54px !important;
        left: 8px !important;
        right: 8px !important;
        width: auto !important;
        max-width: none !important;
        max-height: calc(100vh - 66px) !important;
        border-radius: 12px !important;
        box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.2), 0 8px 10px -6px rgba(15, 23, 42, 0.1) !important;
        z-index: 10006 !important;
    }
    .fx-notif-header {
        padding: 10px 12px 8px 12px !important;
    }
    .fx-notif-title {
        font-size: 13px !important;
    }
    .fx-notif-badge-pill {
        font-size: 10px !important;
        padding: 1px 5px !important;
    }
    .fx-notif-mark-all-btn {
        font-size: 11px !important;
        padding: 3px 5px !important;
    }
    .fx-notif-segmented-bar {
        margin: 0 10px 8px 10px !important;
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch !important;
        scrollbar-width: none !important;
        flex-wrap: nowrap !important;
    }
    .fx-notif-segmented-bar::-webkit-scrollbar {
        display: none !important;
    }
    .fx-notif-tab {
        flex: 0 0 auto !important;
        padding: 4px 8px !important;
        font-size: 11px !important;
        white-space: nowrap !important;
    }
    .fx-notif-scroll-area {
        max-height: calc(100vh - 190px) !important;
    }
    .fx-notif-row {
        padding: 10px 12px !important;
        gap: 8px !important;
    }
    .fx-notif-icon-squircle {
        width: 32px !important;
        height: 32px !important;
        min-width: 32px !important;
        font-size: 12px !important;
        border-radius: 8px !important;
    }
    .fx-notif-ref-no {
        max-width: 110px !important;
        font-size: 11.5px !important;
    }
    .fx-notif-time-ago {
        font-size: 10px !important;
    }
    .fx-notif-details {
        font-size: 11px !important;
        line-height: 1.35 !important;
    }
    .fx-notif-status-pill {
        font-size: 9.5px !important;
        padding: 0.5px 5px !important;
    }
    .fx-notif-footer {
        padding: 8px 12px !important;
        font-size: 10.5px !important;
    }
}
</style>

<script>
    function erpNotificationCenter() {
        return {
            open: false,
            loading: false,
            unreadCount: 0,
            totalCount: 0,
            counts: { all: 0, approvals: 0, shipments: 0, system: 0 },
            activeTab: 'all',
            notifications: [],
            pollTimer: null,

            async init() {
                await this.fetchNotifications();
                if (!this.pollTimer) {
                    this.pollTimer = setInterval(() => {
                        this.fetchNotifications(true);
                    }, 45000);
                }
            },

            async fetchNotifications(isBackground = false) {
                if (!isBackground) this.loading = true;
                try {
                    const res = await fetch('{{ route("api.notifications.index") }}', {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    if (res.ok) {
                        const data = await res.json();
                        if (data.success) {
                            this.notifications = data.notifications || [];
                            this.unreadCount = data.unread_count || 0;
                            this.totalCount = data.total_count || 0;
                            this.counts = data.counts || { all: 0, approvals: 0, shipments: 0, system: 0 };
                        }
                    }
                } catch (err) {
                    // silently handle network glitches
                } finally {
                    if (!isBackground) this.loading = false;
                }
            },

            get filteredNotifications() {
                if (this.activeTab === 'all') return this.notifications;
                return this.notifications.filter(n => n.category === this.activeTab);
            },

            async markAsRead(item) {
                if (!item.is_read) {
                    item.is_read = true;
                    if (this.unreadCount > 0) this.unreadCount--;
                    try {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                        await fetch('{{ route("api.notifications.mark-read") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': token,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ id: item.id })
                        });
                    } catch (e) {}
                }
                if (item.link) {
                    window.location.href = item.link;
                }
            },

            async markAllRead() {
                const unreadItems = this.notifications.filter(n => !n.is_read);
                if (unreadItems.length === 0) return;
                
                unreadItems.forEach(n => n.is_read = true);
                this.unreadCount = 0;

                try {
                    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                    await fetch('{{ route("api.notifications.mark-all-read") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ ids: unreadItems.map(n => n.id) })
                    });
                } catch (e) {}
            }
        };
    }
</script>
