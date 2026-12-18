@props(['heading', 'lead'])
<div class="grid min-h-[70vh] items-center gap-12 lg:grid-cols-[minmax(0,1fr)_minmax(0,26rem)]">
    <div class="hidden lg:block" aria-hidden="true">
        <div class="vinyl mx-auto w-full max-w-md opacity-90"><div class="vinyl-label"></div></div>
    </div>
    <section class="w-full max-w-md">
        <h1 class="display-mega">{{ $heading }}</h1>
        <p class="mt-3 text-muted">{{ $lead }}</p>
        <div class="mt-8">{{ $slot }}</div>
    </section>
</div>
