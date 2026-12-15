@extends('layouts.base', ['entry' => 'resources/js/app.js'])

@section('content')
    <div id="admin" data-user-id="{{ auth()->id() }}" data-name="{{ auth()->user()->name }}" data-email="{{ auth()->user()->email }}"
         data-token="{{ csrf_token() }}" data-logout="{{ route('logout') }}"></div>
@endsection
