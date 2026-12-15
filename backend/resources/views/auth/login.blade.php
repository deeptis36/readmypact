@extends('layouts.base', ['entry' => 'resources/js/login.js'])
@section('title', 'Sign in · ReadMyPact Admin')

@section('content')
    <div id="login" data-action="{{ route('login.store') }}" data-token="{{ csrf_token() }}"
         data-email="{{ is_string(old('email')) ? old('email') : '' }}" data-error="{{ $errors->first() }}"></div>
@endsection
