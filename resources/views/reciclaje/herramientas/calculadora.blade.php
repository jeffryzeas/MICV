<x-reciclaje.pagina titulo="Calculadora" activo="rec-calculadora">
    <x-slot name="header">
        <div class="flex items-center gap-2"><i data-lucide="calculator" class="size-5 text-azul-800"></i><h2 class="text-xl font-bold text-azul-950">Calculadora de pintura</h2></div>
        <p class="text-gray-500 text-sm mt-1">Solo calcula, no guarda nada. 1 cubeta = 5 gal de pintura + 2 gal de thinner.</p>
    </x-slot>

    <div class="max-w-3xl mx-auto space-y-6">
        {{-- PINTURA POR LOTE --}}
        <div class="bg-white rounded-xl shadow p-6">
            <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-4"><i data-lucide="paint-bucket" class="size-4"></i> Pintura (por lote)</h3>
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Cantidad de estañones (lote)</label>
                    <div class="relative"><i data-lucide="package" class="absolute left-3 top-3 size-4 text-gray-400"></i><input id="pLote" type="number" step="1" value="100" class="w-full rounded-lg border-gray-300 pl-9 focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Estañones que se pintan con 1 cubeta</label>
                    <div class="relative"><i data-lucide="spray-can" class="absolute left-3 top-3 size-4 text-gray-400"></i><input id="pPintados" type="number" step="0.01" value="88" class="w-full rounded-lg border-gray-300 pl-9 focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-5">
                <div class="bg-azul-50 rounded-xl p-4 flex items-center gap-3">
                    <div class="size-10 rounded-lg bg-azul-800/10 flex items-center justify-center shrink-0"><i data-lucide="paint-bucket" class="size-5 text-azul-800"></i></div>
                    <div><div class="text-[11px] uppercase text-azul-800 font-bold">Cubetas</div><div id="rCubetas" class="text-2xl font-bold text-azul-950 leading-none">—</div></div>
                </div>
                <div class="bg-oro-500/10 rounded-xl p-4 flex items-center gap-3">
                    <div class="size-10 rounded-lg bg-oro-500/20 flex items-center justify-center shrink-0"><i data-lucide="droplet" class="size-5 text-oro-700"></i></div>
                    <div><div class="text-[11px] uppercase text-oro-700 font-bold">Gal. pintura</div><div id="rPintura" class="text-2xl font-bold text-azul-950 leading-none">—</div></div>
                </div>
                <div class="bg-emerald-50 rounded-xl p-4 flex items-center gap-3">
                    <div class="size-10 rounded-lg bg-emerald-500/15 flex items-center justify-center shrink-0"><i data-lucide="droplets" class="size-5 text-emerald-600"></i></div>
                    <div><div class="text-[11px] uppercase text-emerald-700 font-bold">Gal. thinner</div><div id="rThinner" class="text-2xl font-bold text-azul-950 leading-none">—</div></div>
                </div>
            </div>
            <p class="text-xs text-gray-400 mt-3 flex items-center gap-1"><i data-lucide="info" class="size-3.5"></i> Si con 1 cubeta pintaste 88 de un lote de 100 → 1.14 cubetas, 5.68 gal de pintura y 2.27 gal de thinner.</p>
        </div>

        {{-- REVERSA --}}
        <div class="bg-white rounded-xl shadow p-6">
            <h3 class="flex items-center gap-2 text-sm font-bold uppercase text-azul-800 mb-4"><i data-lucide="repeat" class="size-4"></i> De cubetas a galones</h3>
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Cubetas</label>
                    <div class="relative"><i data-lucide="paint-bucket" class="absolute left-3 top-3 size-4 text-gray-400"></i><input id="rvCubetas" type="number" step="0.01" value="1" class="w-full rounded-lg border-gray-300 pl-9 focus:border-azul-600 focus:ring-azul-600"></div>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-5">
                <div class="bg-oro-500/10 rounded-xl p-4 flex items-center gap-3">
                    <div class="size-10 rounded-lg bg-oro-500/20 flex items-center justify-center shrink-0"><i data-lucide="droplet" class="size-5 text-oro-700"></i></div>
                    <div><div class="text-[11px] uppercase text-oro-700 font-bold">Gal. pintura</div><div id="rvPintura" class="text-2xl font-bold text-azul-950 leading-none">—</div></div>
                </div>
                <div class="bg-emerald-50 rounded-xl p-4 flex items-center gap-3">
                    <div class="size-10 rounded-lg bg-emerald-500/15 flex items-center justify-center shrink-0"><i data-lucide="droplets" class="size-5 text-emerald-600"></i></div>
                    <div><div class="text-[11px] uppercase text-emerald-700 font-bold">Gal. thinner</div><div id="rvThinner" class="text-2xl font-bold text-azul-950 leading-none">—</div></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        var GAL_PINTURA = 5, GAL_THINNER = 2;
        function num(id){ return parseFloat(document.getElementById(id).value) || 0; }
        function fmt(n){ return (Math.round(n*100)/100).toString(); }
        function calcPintura(){
            var lote = num('pLote'), pintados = num('pPintados');
            var cubetas = pintados > 0 ? lote / pintados : 0;
            document.getElementById('rCubetas').textContent = fmt(cubetas);
            document.getElementById('rPintura').textContent = fmt(cubetas * GAL_PINTURA);
            document.getElementById('rThinner').textContent = fmt(cubetas * GAL_THINNER);
        }
        function calcReversa(){
            var cub = num('rvCubetas');
            document.getElementById('rvPintura').textContent = fmt(cub * GAL_PINTURA);
            document.getElementById('rvThinner').textContent = fmt(cub * GAL_THINNER);
        }
        ['pLote','pPintados'].forEach(function(id){ document.getElementById(id).addEventListener('input', calcPintura); });
        document.getElementById('rvCubetas').addEventListener('input', calcReversa);
        calcPintura(); calcReversa();
    </script>
</x-reciclaje.pagina>
