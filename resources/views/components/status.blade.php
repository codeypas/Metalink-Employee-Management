@props(['value'])
@php
    $map = [
        'pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'cancelled' => 'gray',
        'todo' => 'gray', 'in_progress' => 'aqua', 'review' => 'teal', 'blocked' => 'red', 'done' => 'green',
        'open' => 'aqua', 'resolved' => 'green', 'closed' => 'gray',
        'planned' => 'gray', 'active' => 'green', 'on_hold' => 'amber', 'completed' => 'green',
        'available' => 'green', 'assigned' => 'aqua', 'repair' => 'amber', 'retired' => 'gray',
        'submitted' => 'aqua', 'acknowledged' => 'green', 'inactive' => 'gray',
        'low' => 'gray', 'medium' => 'aqua', 'high' => 'amber', 'urgent' => 'red',
    ];
@endphp
<x-badge :tone="$map[$value] ?? 'gray'" {{ $attributes }}>{{ str($value)->replace('_', ' ')->ucfirst() }}</x-badge>
