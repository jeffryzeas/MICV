@props(['m', 'req' => true])
<x-iglesia.f n="primer_nombre" t="Primer nombre" :v="$m->primer_nombre" :req="$req" maxlength="60" placeholder="Ej: María" /><x-iglesia.f n="segundo_nombre" t="Segundo nombre" :v="$m->segundo_nombre" maxlength="60" placeholder="Ej: José" />
<x-iglesia.f n="primer_apellido" t="Primer apellido" :v="$m->primer_apellido" :req="$req" maxlength="60" placeholder="Ej: López" /><x-iglesia.f n="segundo_apellido" t="Segundo apellido" :v="$m->segundo_apellido" maxlength="60" placeholder="Ej: Ruiz" />
