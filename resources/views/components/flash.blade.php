{{-- One-off messages after an action ("Password changed"). Never put a password, code or key in a flash message. --}}
@if (session('status'))
    <div role="status" class="mb-4 rounded-md border border-success/40 bg-success/10 px-4 py-3 text-success">{{ session('status') }}</div>
@endif
@if (session('error'))
    <div role="alert" class="mb-4 rounded-md border border-destructive/40 bg-destructive/10 px-4 py-3 text-destructive">{{ session('error') }}</div>
@endif
