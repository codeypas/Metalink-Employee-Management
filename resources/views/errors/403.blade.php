@extends('errors.layout')
@section('code', '403')
@section('title', "You don't have access")
@section('message', ($exception ?? null)?->getMessage() ?: 'This page is limited to certain roles. If you think you should see it, ask HR to check your role.')
