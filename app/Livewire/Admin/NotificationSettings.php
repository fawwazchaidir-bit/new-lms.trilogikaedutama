<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\RequiresAdmin;
use App\Models\NotificationSetting;
use Livewire\Component;

class NotificationSettings extends Component
{
    // L-13a: komponen ini tidak dirutekan (menu "belum diminta atasan"), tetapi setiap komponen admin wajib punya penjaga
    // supaya tidak aktif tanpa pemeriksaan bila suatu saat dirutekan (dikunci PenjagaStrukturKewenanganTest).
    use RequiresAdmin;

    public $settings = [];

    public function mount()
    {
        $this->loadSettings();
    }

    public function loadSettings()
    {
        $allSettings = NotificationSetting::all();
        foreach ($allSettings as $setting) {
            $this->settings[$setting->key] = $setting->type === 'boolean'
                ? (bool) $setting->value
                : $setting->value;
        }
    }

    public function updateSetting($key, $value)
    {
        NotificationSetting::setValue($key, $value);
        $this->settings[$key] = $value;
        session()->flash('success', 'Pengaturan berhasil disimpan.');
    }

    public function toggleSetting($key)
    {
        $current = $this->settings[$key] ?? false;
        $newValue = !$current;
        $this->settings[$key] = $newValue;
        NotificationSetting::setValue($key, $newValue ? '1' : '0');
        session()->flash('success', 'Pengaturan berhasil diperbarui.');
    }

    public function saveReminderSettings()
    {
        $this->validate([
            'settings.reminder_inactive_days' => 'required|integer|min:1|max:30',
            'settings.reminder_frequency_days' => 'required|integer|min:1|max:30',
            'settings.reminder_send_time' => 'required|string',
        ]);

        NotificationSetting::setValue('reminder_inactive_days', $this->settings['reminder_inactive_days']);
        NotificationSetting::setValue('reminder_frequency_days', $this->settings['reminder_frequency_days']);
        NotificationSetting::setValue('reminder_send_time', $this->settings['reminder_send_time']);

        session()->flash('success', 'Pengaturan reminder berhasil disimpan.');
    }

    public function render()
    {
        $toggleSettings = NotificationSetting::where('group', 'toggle')->get();
        $reminderSettings = NotificationSetting::where('group', 'reminder')->get();

        return view('livewire.admin.notification-settings', [
            'toggleSettings' => $toggleSettings,
            'reminderSettings' => $reminderSettings,
        ]);
    }
}
