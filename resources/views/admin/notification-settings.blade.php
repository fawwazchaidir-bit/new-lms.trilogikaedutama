@extends('layouts.admin')

@section('title', 'Pengaturan Notifikasi')

@section('content')
    <div class="py-6">
        <h1 class="text-base font-bold text-gray-900">Pengaturan Notifikasi</h1>
        <p class="text-gray-500 text-sm mt-1">Konfigurasi jenis notifikasi dan pengaturan reminder otomatis</p>
    </div>

    <livewire:admin.notification-settings />
@endsection