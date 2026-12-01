<!-- Category 1: Views & Navigation Pages -->
<div x-show="filteredPages.length > 0">
    <div class="px-3 py-1 bg-gray-50 border-y border-gray-100 flex items-center justify-between">
        <span class="text-[10px] font-bold text-gray-500 uppercase tracking-wider"><i class="fa fa-compass text-gray-400 mr-1"></i> Navigation Views & Pages</span>
        <span class="text-[9px] font-semibold text-gray-400" x-text="filteredPages.length + ' page(s)'"></span>
    </div>
    <template x-for="(page, idx) in filteredPages" :key="page.url">
        <div @click="navigate(page.url)"
             @mouseenter="selectedIndex = idx"
             class="px-3 py-2 flex items-center justify-between cursor-pointer border-b border-gray-50 transition-colors"
             :class="selectedIndex === idx ? 'bg-gray-100/80 border-l-4 border-l-gray-600 pl-2.5' : 'hover:bg-gray-50'">
            <div class="flex items-center space-x-2.5">
                <div class="w-7 h-7 rounded bg-gray-100 text-gray-500 flex items-center justify-center flex-shrink-0">
                    <i class="text-[12px] text-gray-500" :class="['fa', page.icon || 'fa-folder-o']"></i>
                </div>
                <div>
                    <div class="text-[12px] font-bold text-gray-800" x-text="page.name"></div>
                    <div class="text-[10px] font-semibold text-gray-400" x-text="page.category"></div>
                </div>
            </div>
            <span class="text-[10px] font-semibold text-gray-600 bg-gray-100 px-2 py-0.5 rounded flex-shrink-0 ml-2">Go to View &rarr;</span>
        </div>
    </template>
</div>

<!-- Category 2: Database Records & Shipments -->
<div x-show="dbResults.length > 0">
    <div class="px-3 py-1 bg-gray-50 border-y border-gray-100 flex items-center justify-between">
        <span class="text-[10px] font-bold text-gray-500 uppercase tracking-wider"><i class="fa fa-database text-gray-400 mr-1"></i> Database Records & Shipments</span>
        <span class="text-[9px] font-semibold text-gray-400" x-text="dbResults.length + ' record(s)'"></span>
    </div>
    <template x-for="(record, idx) in dbResults" :key="record.url + idx">
        <div @click="navigate(record.url)"
             @mouseenter="selectedIndex = filteredPages.length + idx"
             class="px-3 py-2 flex items-center justify-between cursor-pointer border-b border-gray-50 transition-colors"
             :class="selectedIndex === (filteredPages.length + idx) ? 'bg-gray-100/80 border-l-4 border-l-gray-600 pl-2.5' : 'hover:bg-gray-50'">
            <div class="flex items-center space-x-2.5 min-w-0">
                <div class="w-7 h-7 rounded bg-gray-100 text-gray-600 flex items-center justify-center flex-shrink-0">
                    <i class="text-[12px] text-gray-600" :class="['fa', record.icon || 'fa-file-text-o']"></i>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span class="text-[12px] font-bold text-gray-900" x-text="record.title"></span>
                        <span class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-gray-200 text-gray-700" x-text="record.category"></span>
                    </div>
                    <div class="text-[10px] font-medium text-gray-500 truncate" x-text="record.subtitle"></div>
                </div>
            </div>
            <span class="text-[10px] font-semibold text-gray-600 bg-gray-100 px-2 py-0.5 rounded flex-shrink-0 ml-2">Open &rarr;</span>
        </div>
    </template>
</div>

<!-- Empty State -->
<div x-show="!loading && filteredPages.length === 0 && dbResults.length === 0" class="px-4 py-6 text-center text-gray-400">
    <i class="fa fa-search text-2xl mb-2 text-gray-400 block"></i>
    <span class="text-[12px] font-medium">No views or records found matching "<span x-text="query" class="font-bold text-gray-600"></span>"</span>
</div>

<!-- Footer tip -->
<div class="px-3 py-1.5 bg-gray-50/80 border-t border-gray-100 flex items-center justify-between text-[10px] text-gray-400">
    <span>Press <kbd class="px-1 py-0.5 bg-white border border-gray-300 rounded font-mono text-[9px]">↑</kbd> <kbd class="px-1 py-0.5 bg-white border border-gray-300 rounded font-mono text-[9px]">↓</kbd> to navigate, <kbd class="px-1 py-0.5 bg-white border border-gray-300 rounded font-mono text-[9px]">Enter</kbd> to select</span>
    <span><kbd class="px-1 py-0.5 bg-white border border-gray-300 rounded font-mono text-[9px]">Esc</kbd> to close</span>
</div>
