@extends('layouts.guard')

@section('title', 'My Profile Settings')

@section('content')
@include('partials.profile-content', [
    'passwordUpdateUrl' => '/guard/profile/password',
    'accentColor' => 'var(--guard-primary, #1e3a8a)',
    'confirmButtonColor' => '#1e3a8a',
])
@endsection
