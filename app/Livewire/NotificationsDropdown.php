<?php

namespace App\Livewire;

use Livewire\Component;

class NotificationsDropdown extends Component
{
    public function markAsRead($notificationId)
    {
        $notification = auth()->user()->notifications()->find($notificationId);
        if ($notification) {
            $notification->markAsRead();
            
            // Redirect based on notification type
            if (isset($notification->data['url'])) {
                return redirect($notification->data['url']);
            }
        }
    }

    public function markAllAsRead()
    {
        auth()->user()->unreadNotifications->markAsRead();
    }

    public function render()
    {
        return view('livewire.notifications-dropdown', [
            'notifications' => auth()->user()->unreadNotifications()->take(5)->get(),
            'unreadCount' => auth()->user()->unreadNotifications()->count()
        ]);
    }
}
