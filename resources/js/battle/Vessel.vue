<script lang="ts">
import { shallowRef } from 'vue'
const hulls = shallowRef<string[]>([])
let requested = false
async function prepareModels() {
    if (requested || typeof WebGL2RenderingContext === 'undefined') return
    requested = true
    try {
        const {renderFleet} = await import('./shipModels')
        hulls.value = renderFleet()
    } catch {
        // The 2D chart remains interactive even with WebGL disabled or unavailable.
    }
}
</script>
<script setup lang="ts">
import { computed, watch } from 'vue'
import { shipLengths } from './targeting'
const props = defineProps<{index: number, render3d?: boolean}>()
const end = computed(() => shipLengths[props.index] * 24)
watch(() => props.render3d, enabled => { if (enabled) void prepareModels() }, {immediate: true})
</script>
<template>
    <img v-if="render3d && hulls[index]" class="unit" :src="hulls[index]" alt="" draggable="false">
    <svg v-else aria-hidden="true" class="unit" :viewBox="'0 0 '+end+' 24'" fill="currentColor">
        <g v-if="index === 3">
            <path d="M4 11H9V4H13L15 11H62V13H15L13 20H9V13H4Z"/>
            <ellipse cx="38" cy="12" rx="32" ry="6" stroke="#0a2131" stroke-width="1"/>
            <rect x="40" y="4" width="4" height="16" fill="#7c98a8"/>
            <rect x="34" y="10" width="13" height="4" rx="2" fill="#21364d"/>
            <path d="M16 12H31" stroke="#274356" stroke-width="2" stroke-dasharray="2"/>
        </g>
        <g v-else-if="index === 0">
            <path d="M3 6H22L26 2H90L97 5H116L119 10L118 19H108L101 21H33L29 19H3Z" stroke="#0a2131"/>
            <path d="M5 8L91 5H116V17H5Z" fill="#496278"/>
            <path d="M6 13L114 10" fill="none" stroke="#e8dfc9" stroke-dasharray="5 2"/>
            <path d="M8 16L113 13M6 10L114 7" stroke="#c0d1d7" stroke-width=".7"/>
            <path d="M54 18H72" stroke="#061928" stroke-width="5"/>
            <path d="M55 18H72" stroke="#f9c474" stroke-width="2" stroke-dasharray="3"/>
        </g>
        <g v-else>
            <path :d="'M3 6L10 4H'+(end-23)+'Q'+(end-12)+' 4 '+(end-2)+' 12Q'+(end-12)+' 20 '+(end-23)+' 20H10L3 18Z'" stroke="#061e30"/>
            <rect x="9" y="6" :width="end-29" height="12" rx="4" fill="#435f71"/>
            <path :d="'M'+(end-15)+' 11h10m-10 2h10'" stroke="#172f46" stroke-width="1.5"/>
            <circle :cx="end-16" cy="12" r="4.5" stroke="#354958"/>
            <circle cx="11" cy="12" r="4" stroke="#182c3f" stroke-width="1.5"/>
            <rect :x="end/2-8" y="8" width="11" height="8" rx="1"/>
            <rect :x="end/2-1" y="6" width="6" height="12" fill="#7797ad" stroke="#183044"/>
            <circle :cx="end/2-4" cy="12" r="2.5" fill="#182c3f"/>
            <path :d="'M'+(end/2+2)+' 6V18'" stroke="#f4ce83" stroke-width="2"/>
        </g>
    </svg>
</template>
<style scoped>
.unit {display:block;width:100%;height:100%;color:#c6dae6;filter:drop-shadow(0 2px 2px #000b);pointer-events:none;user-select:none}
</style>
