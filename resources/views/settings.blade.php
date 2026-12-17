@extends('statamic::layout')
@section('title', 'Alt Commerce')

@section('content')
    <alt-commerce-settings-form
        action="{{ cp_route('alt-commerce.settings.update') }}"
        :blueprint='@json($blueprint)'
        :meta='@json($meta)'
        :values='@json($values)'
    ></alt-commerce-settings-form>
@endsection
