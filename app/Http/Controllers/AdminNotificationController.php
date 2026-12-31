<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\OptionsNotification;
use App\Models\OptionsServer;
use Illuminate\Http\Request;

class AdminNotificationController extends Controller
{
    public function index()
    {
        $notifications = OptionsNotification::orderByDesc('created_at')->get();
        $servers = OptionsServer::orderByDesc('is_default')->orderBy('server_name')->get();
        return view('admin.notifications', compact('notifications', 'servers'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'type'          => 'required|in:info,warning,maintenance,event',
            'instance_slug' => 'nullable|string|max:64|regex:/^[a-z0-9_-]+$/',
            'message'       => 'required|string|max:500',
            'url'           => 'nullable|url|max:255|starts_with:https://,http://',
            'expires_at'    => 'nullable|date|after:now',
        ]);

        $notification = OptionsNotification::create([
            'type'          => $request->type,
            'instance_slug' => $request->filled('instance_slug') ? strtolower(trim($request->instance_slug)) : null,
            'message'       => $request->message,
            'url'           => $request->url,
            'active'        => true,
            'expires_at'    => $request->expires_at,
        ]);

        AuditLog::record('notification.create', $notification);

        return redirect()->route('admin.notifications')->with('success', __('messages.flash.notification_created'));
    }

    public function toggle(OptionsNotification $notification)
    {
        $notification->update(['active' => !$notification->active]);
        AuditLog::record('notification.toggle', $notification);

        return redirect()->route('admin.notifications')->with('success', __('messages.flash.notification_toggled'));
    }

    public function destroy(OptionsNotification $notification)
    {
        AuditLog::record('notification.delete', $notification);
        $notification->delete();

        return redirect()->route('admin.notifications')->with('success', __('messages.flash.notification_deleted'));
    }
}
