@extends('layouts.finance')

@section('title', 'My Profile Settings')

@section('content')
@include('partials.profile-content', [
    'passwordUpdateUrl' => '/finance/profile/password',
    'accentColor' => 'var(--primary, #1a2e4a)',
    'confirmButtonColor' => '#1a2e4a',
])
@endsection
