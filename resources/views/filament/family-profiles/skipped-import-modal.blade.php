<div class="space-y-3">
    <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
        Total de registros omitidos: <span class="font-semibold">{{ count($items) }}</span>
    </p>

    <div class="max-h-80 overflow-auto rounded-lg border border-gray-200 dark:border-gray-700">
        <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-700">
            <thead class="sticky top-0 bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                <tr>
                    <th class="px-3 py-2">Tipo</th>
                    <th class="px-3 py-2">Nombre</th>
                    <th class="px-3 py-2">CURP / ID</th>
                    <th class="px-3 py-2">Motivo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-900">
                @foreach ($items as $item)
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                        <td class="whitespace-nowrap px-3 py-2 font-medium text-gray-900 dark:text-gray-100">
                            {{ $item['type'] }}
                        </td>
                        <td class="px-3 py-2 text-gray-800 dark:text-gray-200">
                            {{ $item['name'] }}
                        </td>
                        <td class="whitespace-nowrap px-3 py-2 font-mono text-xs text-gray-600 dark:text-gray-300">
                            {{ $item['identifier'] }}
                        </td>
                        <td class="px-3 py-2 text-gray-600 dark:text-gray-300">
                            {{ $item['reason'] }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
