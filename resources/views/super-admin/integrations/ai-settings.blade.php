@extends('super-admin.layout')

@section('content')
<div style="padding: 16px; max-width: 900px; margin: 0 auto;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h2 style="font-size: 18px; font-weight: 600; color: #1e293b; margin: 0 0 4px 0;">
                <i class="fa fa-microchip" style="color: #405189; margin-right: 8px;"></i> Truly Universal AI Engine
            </h2>
            <p style="margin: 0; font-size: 13px; color: #64748b;">Configure any AI provider (OpenAI, Grok, Groq, OpenRouter, Gemini) instantly.</p>
        </div>

        <div style="display: flex; align-items: center; gap: 10px;" x-data="aiPingTester()">
            <span :style="statusStyle" style="font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 9999px; display: inline-flex; align-items: center; gap: 6px;">
                <i class="fa fa-circle" style="font-size: 7px;"></i>
                <span x-text="statusText"></span>
            </span>

            <button type="button" @click="pingAi" :disabled="pinging" style="height: 32px; padding: 0 14px; font-size: 12px; font-weight: 600; color: #fff; background: #405189; border: none; border-radius: 4px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: background 0.15s ease;" onmouseover="this.style.background='#334155'" onmouseout="this.style.background='#405189'">
                <i class="fa fa-bolt" :class="pinging ? 'fa-spin' : ''"></i>
                <span x-text="pinging ? 'Pinging Engine...' : 'Test Connectivity'"></span>
            </button>
        </div>
    </div>

    {{-- Sub-Navigation Tabs --}}
    <div style="display: flex; gap: 20px; border-bottom: 1px solid #e2e8f0; margin-bottom: 20px;">
        <a href="{{ route('super-admin.carrier-tracking.index') }}" style="text-decoration: none; padding-bottom: 8px; font-size: 13px; font-weight: 500; color: #64748b;">
            <i class="fa fa-ship" style="margin-right: 4px;"></i> Carrier Tracking (ShipmentBeat)
        </a>
        <a href="{{ route('super-admin.ai-settings.index') }}" style="text-decoration: none; padding-bottom: 8px; font-size: 13px; font-weight: 600; color: #0ab39c; border-bottom: 2px solid #0ab39c;">
            <i class="fa fa-microchip" style="margin-right: 4px;"></i> AI Engine API (Gemini)
        </a>
        <a href="{{ route('super-admin.ai-settings.credits') }}" style="text-decoration: none; padding-bottom: 8px; font-size: 13px; font-weight: 500; color: #64748b;">
            <i class="fa fa-bolt" style="margin-right: 4px; color: #f59e0b;"></i> AI Credits & Pricing Engine
        </a>
        <a href="{{ route('super-admin.integrations.api-keys') }}" style="text-decoration: none; padding-bottom: 8px; font-size: 13px; font-weight: 500; color: #64748b;">
            <i class="fa fa-key" style="margin-right: 4px;"></i> API Keys & Webhooks Console
        </a>
    </div>

    @if(session('success'))
        <div style="display: none; margin-bottom: 20px; padding: 12px 16px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; border-radius: 6px; font-size: 13px; align-items: center;">
            <i class="fa fa-check-circle" style="margin-right: 8px; font-size: 16px;"></i> {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div style="margin-bottom: 20px; padding: 12px 16px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; border-radius: 6px; font-size: 13px; display: flex; align-items: center;">
            <i class="fa fa-exclamation-circle" style="margin-right: 8px; font-size: 16px;"></i> {{ session('error') }}
        </div>
    @endif

    @if (isset($errors) && $errors->any())
        <div style="margin-bottom: 20px; padding: 12px 16px; background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; border-radius: 6px; font-size: 13px;">
            <ul style="margin: 0; padding-left: 20px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
        
        <form method="POST" action="{{ route('super-admin.ai-settings.update') }}">
            @csrf
            
            <div style="padding: 24px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
                <label style="display: block; font-size: 14px; font-weight: 600; color: #1e293b; margin-bottom: 12px;">API Endpoint Format</label>
                <div style="display: flex; gap: 16px;">
                    
                    <label style="flex: 1; border: 2px solid {{ $settings->api_type == 'openai_compatible' ? '#405189' : '#e2e8f0' }}; border-radius: 8px; padding: 16px; cursor: pointer; transition: all 0.2s; background: {{ $settings->api_type == 'openai_compatible' ? '#f0f4ff' : '#fff' }}; position: relative;" onclick="document.getElementById('type-openai').checked = true; highlightProvider('openai_compatible'); toggleFields('openai_compatible');">
                        <input type="radio" name="api_type" id="type-openai" value="openai_compatible" {{ $settings->api_type == 'openai_compatible' ? 'checked' : '' }} style="position: absolute; opacity: 0;">
                        <div style="display: flex; align-items: center;">
                            <div style="width: 40px; height: 40px; background: #0f172a; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; margin-right: 12px;">
                                <i class="fa fa-code"></i>
                            </div>
                            <div>
                                <h3 style="margin: 0 0 4px 0; font-size: 15px; font-weight: 600; color: #1e293b;">Standard / OpenAI Compatible</h3>
                                <p style="margin: 0; font-size: 12px; color: #64748b;">Supports Grok, OpenAI, Groq, OpenRouter etc.</p>
                            </div>
                            @if($settings->api_type == 'openai_compatible')
                                <i class="fa fa-check-circle check-icon" style="color: #405189; position: absolute; top: 16px; right: 16px; font-size: 18px;"></i>
                            @endif
                        </div>
                    </label>

                    <label style="flex: 1; border: 2px solid {{ $settings->api_type == 'gemini' ? '#405189' : '#e2e8f0' }}; border-radius: 8px; padding: 16px; cursor: pointer; transition: all 0.2s; background: {{ $settings->api_type == 'gemini' ? '#f0f4ff' : '#fff' }}; position: relative;" onclick="document.getElementById('type-gemini').checked = true; highlightProvider('gemini'); toggleFields('gemini');">
                        <input type="radio" name="api_type" id="type-gemini" value="gemini" {{ $settings->api_type == 'gemini' ? 'checked' : '' }} style="position: absolute; opacity: 0;">
                        <div style="display: flex; align-items: center;">
                            <div style="width: 40px; height: 40px; background: #1a73e8; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: bold; margin-right: 12px;">
                                G
                            </div>
                            <div>
                                <h3 style="margin: 0 0 4px 0; font-size: 15px; font-weight: 600; color: #1e293b;">Google Gemini</h3>
                                <p style="margin: 0; font-size: 12px; color: #64748b;">Native Google API format.</p>
                            </div>
                            @if($settings->api_type == 'gemini')
                                <i class="fa fa-check-circle check-icon" style="color: #405189; position: absolute; top: 16px; right: 16px; font-size: 18px;"></i>
                            @endif
                        </div>
                    </label>

                </div>
            </div>

            <div style="padding: 24px;">
                <h3 style="margin: 0 0 16px 0; font-size: 15px; font-weight: 600; color: #1e293b; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px;">Connection Details</h3>
                
                <div id="base_url_container" style="margin-bottom: 16px; {{ $settings->api_type == 'gemini' ? 'display: none;' : '' }}">
                    <label style="display: block; font-size: 13px; font-weight: 500; color: #475569; margin-bottom: 6px;">Base URL</label>
                    <input type="url" name="base_url" id="base_url" value="{{ $settings->base_url }}" placeholder="https://api.openai.com/v1" style="width: 100%; height: 38px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 4px; outline: none; background: #fff;">
                    <p style="margin: 4px 0 0 0; font-size: 11px; color: #64748b;">
                        Examples: <br>
                        • <strong>OpenAI:</strong> <code>https://api.openai.com/v1</code> <br>
                        • <strong>Grok (xAI):</strong> <code>https://api.x.ai/v1</code> <br>
                        • <strong>OpenRouter:</strong> <code>https://openrouter.ai/api/v1</code>
                    </p>
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 13px; font-weight: 500; color: #475569; margin-bottom: 6px;">API Key</label>
                    <input type="password" name="api_key" value="{{ $settings->api_key }}" placeholder="Your secret API key..." style="width: 100%; height: 38px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 4px; outline: none;">
                </div>

                <div style="margin-bottom: 16px;">
                    <label style="display: block; font-size: 13px; font-weight: 500; color: #475569; margin-bottom: 6px;">Model Name</label>
                    <input type="text" name="model_name" value="{{ $settings->model_name }}" placeholder="e.g. grok-2-latest, gpt-4o, gemini-1.5-pro" style="width: 100%; height: 38px; padding: 0 12px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 4px; outline: none;">
                    <p style="margin: 4px 0 0 0; font-size: 11px; color: #64748b;">Enter the exact model string provided by your AI vendor.</p>
                </div>
            </div>

            <div style="padding: 16px 24px; border-top: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: flex-end; align-items: center;">
                <button type="submit" style="height: 38px; padding: 0 20px; font-size: 13px; font-weight: 500; color: #fff; background: #405189; border: none; border-radius: 4px; cursor: pointer;">
                    Save Configuration
                </button>
            </div>
        </form>
    </div>

    <!-- Connection Test Panel (Chatbot) -->
    <div id="ai-tester-container" style="margin-top: 24px; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);" x-data="aiChatBot()">
        <div style="padding: 16px 24px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; font-size: 15px; font-weight: 600; color: #1e293b;">
                <i class="fa fa-comments" style="color: #405189; margin-right: 8px;"></i> AI Configuration Tester
            </h3>
            <span style="font-size: 12px; color: #64748b; background: #e2e8f0; padding: 2px 8px; border-radius: 12px;">Active: {{ $settings->model_name }}</span>
        </div>
        
        <div style="display: flex; flex-direction: column; height: 350px;">
            <!-- Chat Window -->
            <div id="chat-window" style="flex: 1; padding: 24px; overflow-y: auto; background: #fafafa; display: flex; flex-direction: column; gap: 16px;">
                
                <!-- Welcome Message -->
                <div style="display: flex; gap: 12px;">
                    <div style="width: 32px; height: 32px; border-radius: 50%; background: #405189; display: flex; align-items: center; justify-content: center; color: white; flex-shrink: 0;">
                        <i class="fa fa-microchip"></i>
                    </div>
                    <div style="background: #fff; border: 1px solid #e2e8f0; padding: 12px 16px; border-radius: 0 12px 12px 12px; font-size: 13px; color: #334155; max-width: 80%; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                        Hello! I am connected to <strong>{{ $settings->model_name }}</strong> via your configured API. Send me a message to test if the connection is working properly!
                    </div>
                </div>

                <!-- Chat History Rendered via Alpine -->
                <template x-for="(msg, index) in messages" :key="index">
                    <div style="display: flex; gap: 12px;" :style="msg.role === 'user' ? 'flex-direction: row-reverse;' : ''">
                        <div style="width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; flex-shrink: 0;"
                             :style="msg.role === 'user' ? 'background: #0f172a;' : (msg.isError ? 'background: #ef4444;' : 'background: #405189;')">
                            <i class="fa" :class="msg.role === 'user' ? 'fa-user' : (msg.isError ? 'fa-exclamation-triangle' : 'fa-microchip')"></i>
                        </div>
                        <div style="padding: 12px 16px; font-size: 13px; max-width: 80%; box-shadow: 0 1px 2px rgba(0,0,0,0.05); white-space: pre-wrap; word-break: break-word;"
                             :style="msg.role === 'user' ? 'background: #0f172a; color: white; border-radius: 12px 0 12px 12px;' : (msg.isError ? 'background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; border-radius: 0 12px 12px 12px;' : 'background: #fff; border: 1px solid #e2e8f0; color: #334155; border-radius: 0 12px 12px 12px;')"
                             x-text="msg.content">
                        </div>
                    </div>
                </template>

                <!-- Loading Indicator -->
                <div x-show="isLoading" style="display: flex; gap: 12px;">
                    <div style="width: 32px; height: 32px; border-radius: 50%; background: #405189; display: flex; align-items: center; justify-content: center; color: white; flex-shrink: 0;">
                        <i class="fa fa-microchip"></i>
                    </div>
                    <div style="background: #fff; border: 1px solid #e2e8f0; padding: 12px 16px; border-radius: 0 12px 12px 12px; font-size: 13px; color: #64748b; display: flex; align-items: center; gap: 8px;">
                        <i class="fa fa-circle-o-notch fa-spin"></i> Thinking...
                    </div>
                </div>

            </div>

            <!-- Quick Test Chips -->
            <div style="padding: 8px 24px; background: #f8fafc; border-top: 1px solid #f1f5f9; display: flex; gap: 8px; align-items: center; overflow-x: auto;">
                <span style="font-size: 11px; font-weight: 600; color: #64748b; white-space: nowrap;">Sample Tests:</span>
                <button type="button" @click="loadSamplePrompt('PING')" style="font-size: 11px; padding: 3px 10px; border-radius: 12px; background: #fff; border: 1px solid #cbd5e1; color: #334155; cursor: pointer; white-space: nowrap;">
                    <i class="fa fa-bolt" style="color: #f59e0b; margin-right: 4px;"></i> Ping Check
                </button>
                <button type="button" @click="loadSamplePrompt('BL')" style="font-size: 11px; padding: 3px 10px; border-radius: 12px; background: #fff; border: 1px solid #cbd5e1; color: #334155; cursor: pointer; white-space: nowrap;">
                    <i class="fa fa-ship" style="color: #3b82f6; margin-right: 4px;"></i> Ocean B/L Extraction
                </button>
                <button type="button" @click="loadSamplePrompt('INVOICE')" style="font-size: 11px; padding: 3px 10px; border-radius: 12px; background: #fff; border: 1px solid #cbd5e1; color: #334155; cursor: pointer; white-space: nowrap;">
                    <i class="fa fa-file-text-o" style="color: #10b981; margin-right: 4px;"></i> Freight Invoice OCR
                </button>
            </div>

            <!-- Input Area -->
            <div style="padding: 16px 24px; border-top: 1px solid #e2e8f0; background: #fff; display: flex; gap: 12px;">
                <input type="text" x-model="inputText" @keydown.enter="sendMessage" :disabled="isLoading" placeholder="Type a message to test..." style="flex: 1; height: 40px; padding: 0 16px; font-size: 13px; border: 1px solid #cbd5e1; border-radius: 20px; outline: none; transition: border-color 0.2s;">
                <button type="button" @click="sendMessage" :disabled="isLoading || !inputText || inputText.trim() === ''" style="height: 40px; width: 40px; border-radius: 50%; background: #405189; color: white; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: opacity 0.2s;" :style="(isLoading || !inputText || inputText.trim() === '') ? 'opacity: 0.5; cursor: not-allowed;' : ''">
                    <i class="fa fa-paper-plane"></i>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// UI Interactions for the Configuration Form
function highlightProvider(type) {
    const labels = document.querySelectorAll('label[onclick^="document.getElementById"]');
    labels.forEach(l => {
        l.style.borderColor = '#e2e8f0';
        l.style.background = '#fff';
        const icon = l.querySelector('.check-icon');
        if (icon) icon.remove();
    });

    const active = document.querySelector('label[onclick*="'+type+'"]');
    if (active) {
        active.style.borderColor = '#405189';
        active.style.background = '#f0f4ff';
        
        const checkIcon = document.createElement('i');
        checkIcon.className = 'fa fa-check-circle check-icon';
        checkIcon.style.color = '#405189';
        checkIcon.style.position = 'absolute';
        checkIcon.style.top = '16px';
        checkIcon.style.right = '16px';
        checkIcon.style.fontSize = '18px';
        
        active.querySelector('div').appendChild(checkIcon);
    }
}

function toggleFields(type) {
    const baseUrlContainer = document.getElementById('base_url_container');
    const baseUrlInput = document.getElementById('base_url');
    
    if (type === 'gemini') {
        baseUrlContainer.style.display = 'none';
    } else {
        baseUrlContainer.style.display = 'block';
        if (!baseUrlInput.value) {
            baseUrlInput.value = 'https://api.openai.com/v1';
        }
    }
}

function aiPingTester() {
    return {
        pinging: false,
        statusText: '{{ !empty($settings->api_key) ? "API Key Configured" : "Missing Key" }}',
        statusStyle: '{{ !empty($settings->api_key) ? "background: #ecfdf5; color: #047857;" : "background: #fee2e2; color: #991b1b;" }}',

        async pingAi() {
            this.pinging = true;
            this.statusText = 'Probing API...';
            this.statusStyle = 'background: #eff6ff; color: #1d4ed8;';

            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                const response = await fetch("{{ route('super-admin.ai-settings.test') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({ message: 'PING' })
                });
                const data = await response.json();
                if (data.success) {
                    this.statusText = 'Connected (' + (data.latency_ms || 0) + ' ms)';
                    this.statusStyle = 'background: #ecfdf5; color: #047857;';
                } else {
                    this.statusText = 'Connection Error';
                    this.statusStyle = 'background: #fee2e2; color: #991b1b;';
                }
            } catch (e) {
                this.statusText = 'Network Unreachable';
                this.statusStyle = 'background: #fee2e2; color: #991b1b;';
            } finally {
                this.pinging = false;
            }
        }
    };
}

window.aiPingTester = aiPingTester;

// Robust AI Chatbot Alpine.js Component (Works with both initial page load and Turbo soft-nav)
function aiChatBot() {
    return {
        inputText: '',
        isLoading: false,
        messages: [],
        
        loadSamplePrompt(type) {
            if (type === 'PING') {
                this.inputText = 'Respond with PONG and your configured model name if operational.';
            } else if (type === 'BL') {
                this.inputText = 'Extract JSON fields (mbl, vessel, pol, pod, gross_weight, containers) from: "MBL: MSCU9876543, Vessel: MSC MAYA, Port of Loading: CNSHA, Port of Discharge: USLAX, Gross Weight: 21,500 KGS, 1x40HQ Container: MEDU1234567"';
            } else if (type === 'INVOICE') {
                this.inputText = 'Parse invoice data from: "Invoice No: INV-2026-889, Shipper: Apex Global, Consignee: Pacific Retailers, Amount Due: USD 4,500.00, Payment Terms: Net 30"';
            }
        },

        scrollToBottom() {
            setTimeout(() => {
                const win = document.getElementById('chat-window');
                if (win) win.scrollTop = win.scrollHeight;
            }, 60);
        },

        async sendMessage() {
            if (!this.inputText || this.inputText.trim() === '' || this.isLoading) return;
            
            const message = this.inputText.trim();
            this.inputText = '';
            
            // Add user message to thread
            this.messages.push({ role: 'user', content: message, isError: false });
            this.isLoading = true;
            this.scrollToBottom();
            
            try {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
                const response = await fetch("{{ route('super-admin.ai-settings.test') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token
                    },
                    body: JSON.stringify({ message: message })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    this.messages.push({ role: 'ai', content: data.reply, isError: false });
                } else {
                    this.messages.push({ role: 'ai', content: 'Connection Error: ' + (data.error || 'Unknown error occurred'), isError: true });
                }
            } catch (error) {
                this.messages.push({ role: 'ai', content: 'Network Error: Failed to reach the server. Please verify your connection.', isError: true });
            } finally {
                this.isLoading = false;
                this.scrollToBottom();
            }
        }
    };
}

window.aiChatBot = aiChatBot;

// Register component with Alpine immediately
function bootAiChatBot() {
    if (window.Alpine) {
        if (typeof window.Alpine.data === 'function') {
            window.Alpine.data('aiChatBot', aiChatBot);
            window.Alpine.data('aiPingTester', aiPingTester);
        }
        var el = document.getElementById('ai-tester-container');
        if (el && !el._x_dataStack) {
            window.Alpine.initTree(el);
        }
    }
}

if (window.Alpine) {
    bootAiChatBot();
} else {
    document.addEventListener('alpine:init', bootAiChatBot);
}
document.addEventListener('DOMContentLoaded', bootAiChatBot);
document.addEventListener('turbo:load', bootAiChatBot);
</script>
@endsection
