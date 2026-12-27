<div x-show="matches.length" x-cloak role="status" class="{{ $class ?? '' }} rounded-lg bg-stone-50 px-3 py-2 text-sm">
    <p class="text-xs text-stone-600">Already on your list?</p>
    <template x-for="match in matches" :key="match.url">
        <a :href="match.url" target="_blank" rel="noopener" class="block py-1 break-words hover:underline">
            <span x-text="match.title"></span>
            <span class="text-xs text-stone-500" x-text="'· ' + match.place"></span>
        </a>
    </template>
</div>
