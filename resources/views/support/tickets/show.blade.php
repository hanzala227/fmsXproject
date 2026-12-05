<x-layout>
<div style="padding: 16px; min-height: calc(100vh - 60px); background: #f8fafc; display: flex; flex-direction: column; gap: 16px;">
    
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <div style="display: flex; align-items: center; gap: 12px;">
            <a href="{{ route('support.tickets.index') }}" style="color: #64748b; text-decoration: none; font-size: 14px;"><i class="fa fa-arrow-left"></i></a>
            <h2 style="font-size: 16px; font-weight: 700; color: #1e293b; margin: 0;">Ticket #{{ str_pad($ticket->id, 5, '0', STR_PAD_LEFT) }}</h2>
            
            @php
                $colors = [
                    'Open' => ['bg' => '#fef9c3', 'text' => '#854d0e'],
                    'In Progress' => ['bg' => '#dbeafe', 'text' => '#1e40af'],
                    'Resolved' => ['bg' => '#dcfce3', 'text' => '#166534'],
                    'Closed' => ['bg' => '#f1f5f9', 'text' => '#475569'],
                ];
                $color = $colors[$ticket->status] ?? $colors['Open'];
            @endphp
            <span style="background: {{ $color['bg'] }}; color: {{ $color['text'] }}; padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: 600;">
                {{ $ticket->status }}
            </span>
        </div>
    </div>

    @if(session('success'))
    <div style="background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 4px; font-size: 13px; font-weight: 500;">
        <i class="fa fa-check-circle" style="margin-right: 6px;"></i> {{ session('success') }}
    </div>
    @endif

        {{-- Ticket Details Box --}}
        <div style="background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="padding: 16px 20px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: space-between; align-items: flex-start;">
                <div>
                    <h3 style="margin: 0 0 6px 0; font-size: 18px; font-weight: 700; color: #1e293b;">{{ $ticket->title }}</h3>
                    <div style="font-size: 12px; color: #64748b; display: flex; gap: 12px; align-items: center;">
                        <span><i class="fa fa-user-o"></i> {{ $ticket->user->name }}</span>
                        <span style="background: #e0e7ff; color: #3730a3; padding: 2px 6px; border-radius: 4px; font-weight: 600; font-size: 10px;">{{ $ticket->module_name }}</span>
                    </div>
                </div>
                <div style="font-size: 11px; color: #94a3b8; font-weight: 500;">
                    Reported on {{ $ticket->created_at->format('d M, Y h:i A') }}
                </div>
            </div>

            <div style="padding: 24px; color: #334155; font-size: 14px; line-height: 1.6;">
                <h4 style="margin: 0 0 12px 0; font-size: 12px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Bug Description</h4>
                <div style="background: #f8fafc; padding: 16px; border-radius: 6px; border: 1px solid #e2e8f0;">
                    {!! nl2br(e($ticket->description)) !!}
                </div>
            </div>

            @if($ticket->attachments->count() > 0)
            <div style="padding: 0 24px 24px 24px;">
                <h4 style="margin: 0 0 12px 0; font-size: 12px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Attachments ({{ $ticket->attachments->count() }})</h4>
                
                <div style="display: flex; gap: 16px; overflow-x: auto; padding-bottom: 8px;">
                    @foreach($ticket->attachments as $attachment)
                    @php
                        $isImage = preg_match('/\.(jpg|jpeg|png|gif|webp)$/i', $attachment->file_name);
                        $url = str_starts_with($attachment->file_path, 'uploads/') 
                            ? asset($attachment->file_path) 
                            : asset('storage/' . $attachment->file_path);
                    @endphp
                    <a href="{{ $url }}" target="_blank" style="flex: 0 0 auto; width: 150px; text-decoration: none; display: flex; flex-direction: column; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; background: #fff; transition: transform 0.2s, box-shadow 0.2s;" onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 4px 6px rgba(0,0,0,0.1)'" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='none'">
                        @if($isImage)
                            <div style="height: 100px; width: 100%; background: #f1f5f9; display: flex; align-items: center; justify-content: center; overflow: hidden;">
                                <img src="{{ $url }}" alt="{{ $attachment->file_name }}" style="width: 100%; height: 100%; object-fit: cover;" onerror="this.outerHTML='<div style=\'color:#94a3b8;font-size:24px\'><i class=\'fa fa-image\'></i></div>'">
                            </div>
                        @else
                            <div style="height: 100px; width: 100%; background: #f8fafc; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #94a3b8;">
                                <i class="fa fa-file-text-o" style="font-size: 28px; margin-bottom: 8px;"></i>
                                <span style="font-size: 9px; font-weight: 700; text-transform: uppercase;">Document</span>
                            </div>
                        @endif
                        <div style="padding: 8px; font-size: 11px; color: #475569; font-weight: 500; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; border-top: 1px solid #e2e8f0;" title="{{ $attachment->file_name }}">
                            {{ $attachment->file_name }}
                        </div>
                    </a>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- Conversation / Messages Thread --}}
        <div style="background: #fff; border-radius: 8px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin-top: 20px; overflow: hidden;">
            <div style="padding: 16px 24px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: space-between; align-items: center;">
                <h4 style="margin: 0; font-size: 13px; font-weight: 700; color: #0f172a;">
                    <i class="fa fa-comments-o" style="color: #3b82f6; margin-right: 6px;"></i> Conversation ({{ $ticket->messages->count() }})
                </h4>
            </div>

            <div style="padding: 20px 24px; display: flex; flex-direction: column; gap: 14px;">
                @if(session('success'))
                    <div style="display: none; background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 10px 14px; border-radius: 6px; font-size: 12.5px;">
                        <i class="fa fa-check-circle"></i> {{ session('success') }}
                    </div>
                @endif

                @forelse($ticket->messages as $msg)
                    @php
                        $isSupport = $msg->user && $msg->user->isSuperAdmin();
                    @endphp
                    <div style="padding: 14px 16px; border-radius: 8px; border: 1px solid {{ $isSupport ? '#bfdbfe' : '#e2e8f0' }}; background: {{ $isSupport ? '#eff6ff' : '#f8fafc' }};">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; gap: 8px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <strong style="font-size: 12.5px; color: #0f172a;">{{ $msg->user->name ?? 'Support Team' }}</strong>
                                @if($isSupport)
                                    <span style="background: #2563eb; color: #fff; font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 10px; text-transform: uppercase;">Support / Admin</span>
                                @else
                                    <span style="background: #e2e8f0; color: #475569; font-size: 10px; font-weight: 600; padding: 2px 7px; border-radius: 10px;">You</span>
                                @endif
                            </div>
                            <span style="font-size: 11px; color: #64748b;">{{ $msg->created_at?->format('d M, Y h:i A') }}</span>
                        </div>
                        <div style="font-size: 13px; color: #1e293b; line-height: 1.55;">
                            {!! nl2br(e($msg->message)) !!}
                        </div>
                    </div>
                @empty
                    <div style="text-align: center; padding: 20px; color: #94a3b8; font-size: 13px;">
                        No replies yet. Support replies will appear here.
                    </div>
                @endforelse

                <form action="{{ route('support.tickets.message', $ticket->id) }}" method="POST" style="margin-top: 8px; border-top: 1px solid #e2e8f0; padding-top: 16px;">
                    @csrf
                    <label style="display: block; font-size: 12px; font-weight: 600; color: #334155; margin-bottom: 6px;">Add Reply</label>
                    <textarea name="message" rows="3" required placeholder="Write a message to Support..." style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 13px; box-sizing: border-box;"></textarea>
                    <div style="display: flex; justify-content: flex-end; margin-top: 10px;">
                        <button type="submit" style="background: #2563eb; color: #fff; border: none; padding: 8px 18px; border-radius: 6px; font-size: 12.5px; font-weight: 600; cursor: pointer;">
                            <i class="fa fa-paper-plane"></i> Send Message
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</div>
</x-layout>
