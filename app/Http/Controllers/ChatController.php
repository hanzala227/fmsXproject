<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatContact;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function contacts(Request $request)
    {
        $user = $request->user();

        $contacts = ChatContact::where('owner_id', $user->id)
            ->with('contact:id,name,email')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $contacts,
        ]);
    }

    public function addContact(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email',
        ]);

        $validated['email'] = strip_tags(trim($validated['email']));

        $user = $request->user();

        $contactUser = User::where('company_id', $user->company_id)
            ->where('email', $validated['email'])
            ->first();

        if (!$contactUser) {
            return response()->json([
                'success' => false,
                'message' => 'User not found in your company.',
            ], 404);
        }

        if ($contactUser->id === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot add yourself.',
            ], 422);
        }

        $contact = ChatContact::firstOrCreate([
            'owner_id' => $user->id,
            'contact_id' => $contactUser->id,
        ], [
            'company_id' => $user->company_id,
        ]);

        $contact->load('contact:id,name,email');

        return response()->json([
            'success' => true,
            'data' => $contact,
        ], 201);
    }

    public function removeContact(Request $request, ChatContact $contact)
    {
        if ($contact->owner_id !== $request->user()->id) {
            abort(403);
        }

        $contact->delete();

        return response()->json(['success' => true]);
    }

    public function searchUsers(Request $request)
    {
        $user = $request->user();
        $search = strip_tags(trim((string) $request->query('search', '')));

        $query = User::where('company_id', $user->company_id)
            ->where('id', '!=', $user->id);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('email', 'like', '%' . $search . '%')
                    ->orWhere('name', 'like', '%' . $search . '%');
            });
        }

        $users = $query->select('id', 'name', 'email')->limit(10)->get();

        return response()->json([
            'success' => true,
            'data' => $users,
        ]);
    }

    public function page(Request $request)
    {
        return view('chat.index');
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $conversations = ChatConversation::whereHas('participants', function ($q) use ($user) {
            $q->where('user_id', $user->id);
        })
            ->with(['lastMessage.sender', 'participants.user'])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $conversations,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'type' => 'nullable|in:direct,group',
            'title' => 'nullable|string|max:255',
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'integer',
        ]);

        $user = $request->user();
        $type = $validated['type'] ?? 'direct';

        // Only allow users from the same company.
        $allowed = User::whereIn('id', $validated['user_ids'])
            ->where('company_id', $user->company_id)
            ->pluck('id')
            ->toArray();

        if (empty($allowed)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid users found.',
            ], 422);
        }

        // Reuse an existing direct conversation between the same two users.
        if ($type === 'direct' && count($allowed) === 1) {
            $otherId = $allowed[0];
            $existing = ChatConversation::where('type', 'direct')
                ->whereHas('participants', function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                })
                ->whereHas('participants', function ($q) use ($otherId) {
                    $q->where('user_id', $otherId);
                })
                ->whereDoesntHave('participants', function ($q) use ($user, $otherId) {
                    $q->whereNotIn('user_id', [$user->id, $otherId]);
                })
                ->first();

            if ($existing) {
                return response()->json([
                    'success' => true,
                    'data' => $existing->load('participants.user'),
                ]);
            }
        }

        $conversation = ChatConversation::create([
            'type' => $type,
            'title' => $validated['title'] ?? null,
            'created_by' => $user->id,
        ]);

        $ids = array_unique(array_merge([$user->id], $allowed));

        foreach ($ids as $uid) {
            ChatParticipant::create([
                'conversation_id' => $conversation->id,
                'user_id' => $uid,
                'role' => $uid === $user->id ? 'admin' : 'member',
                'joined_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $conversation->load('participants.user'),
        ], 201);
    }

    public function show(Request $request, ChatConversation $conversation)
    {
        if (!$conversation->participants()->where('user_id', $request->user()->id)->exists()) {
            abort(403);
        }

        $messages = $conversation->messages()
            ->with(['sender', 'attachments'])
            ->latest()
            ->limit(50)
            ->get()
            ->reverse()
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'conversation' => $conversation->load('participants.user'),
                'messages' => $messages,
            ],
        ]);
    }

    public function typing(Request $request, ChatConversation $conversation)
    {
        if (!$conversation->participants()->where('user_id', $request->user()->id)->exists()) {
            abort(403);
        }

        Cache::put('chat_typing_' . $conversation->id . '_' . $request->user()->id, true, now()->addSeconds(5));

        return response()->json(['success' => true]);
    }

    public function typingStatus(Request $request, ChatConversation $conversation)
    {
        if (!$conversation->participants()->where('user_id', $request->user()->id)->exists()) {
            abort(403);
        }

        $typingUsers = [];
        foreach ($conversation->participants as $p) {
            if ($p->user_id === $request->user()->id) {
                continue;
            }
            if (Cache::get('chat_typing_' . $conversation->id . '_' . $p->user_id)) {
                $typingUsers[] = $p->user ? $p->user->name : 'Someone';
            }
        }

        return response()->json([
            'success' => true,
            'data' => $typingUsers,
        ]);
    }

    public function sendMessage(Request $request, ChatConversation $conversation)
    {
        if (!$conversation->participants()->where('user_id', $request->user()->id)->exists()) {
            abort(403);
        }

        $validated = $request->validate([
            'body' => 'nullable|string|max:5000',
        ]);

        $body = strip_tags(trim($validated['body'] ?? ''));

        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $request->user()->id,
            'body' => $body,
            'type' => 'text',
        ]);

        Cache::forget('chat_typing_' . $conversation->id . '_' . $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => $message->load(['sender', 'attachments']),
        ], 201);
    }

    public function markRead(Request $request, ChatConversation $conversation)
    {
        if (!$conversation->participants()->where('user_id', $request->user()->id)->exists()) {
            abort(403);
        }

        ChatParticipant::where('conversation_id', $conversation->id)
            ->where('user_id', $request->user()->id)
            ->update(['last_read_at' => now()]);

        return response()->json(['success' => true]);
    }
}