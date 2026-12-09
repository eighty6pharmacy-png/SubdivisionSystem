@extends('layouts.buyer')

@section('title', 'My Profile Settings')

@section('content')
@include('partials.profile-content', [
    'passwordUpdateUrl' => '/buyer/profile/password',
    'accentColor' => 'var(--res-primary, #059669)',
    'confirmButtonColor' => '#059669',
])
@endsection
