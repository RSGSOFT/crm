{{-- Page numbers under a table. --}}
@props(['paginator'])
<div {{ $attributes }}>{{ $paginator->links('pagination.panel') }}</div>
