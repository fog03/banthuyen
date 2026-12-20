import { computed, onBeforeUnmount, ref, watch } from 'vue'
import type { Entry, ViewProps } from './types'

/** Drive transient presentation from committed events only, never from a click.
 * The server determines the next turn even while an effect is still running. */
export function useAnimationManager(props: ViewProps, sound: (name: string) => void) {
    const latest = computed(() => props.room.log.at(-1))
    const seconds = computed(() => Math.min(30, Math.max(0,Math.ceil(props.room.deadline - props.now))))
    const finished = computed(() => ['FINISHED','ABANDONED'].includes(props.room.phase))
    const myTurn = computed(() => !finished.value && props.room.current === props.me)
    const shaking = ref(false)
    const effect = ref<Entry | null>(null)
    const resultsVisible = ref(finished.value)
    const timers = new Set<number>()
    function after(ms: number, fn: () => void) {
        const id = window.setTimeout(() => {timers.delete(id); fn()}, ms)
        timers.add(id)
    }
    watch(() => {
        const e = latest.value
        return e ? [e.turn,e.id,e.type,e.at].join('-') : ''
    }, () => {
        const e = latest.value
        if (!e || e.target == null) return
        const skill = props.room.players.find(p => p.id === e.id)?.commander
        const attack = e.type === 'fire' || skill === 0 || skill === 4
        if (props.settings.animation) {
            effect.value = e
            after(1600,() => { if (effect.value === e) effect.value = null })
        }
        if (attack) {
            sound('fire')
            after(props.settings.animation ? 290 : 0, () => {
                sound(e.hits > 0 ? 'hit' : e.absorbed.length ? 'scan' : 'miss')
                if (e.hits > 0 && props.settings.shake && props.settings.animation) {
                    shaking.value = true
                    after(315, () => { shaking.value = false })
                }
            })
        } else sound('scan')
    })
    watch(myTurn, value => { if (value) sound('turn') })
    watch(seconds, s => { if (myTurn.value && s === 5) sound('warning') })
    watch(finished, value => {
        if (!value) {resultsVisible.value = false; return}
        after(props.settings.animation ? 1160 : 0, () => {
            if (finished.value) {
                resultsVisible.value = true
                sound(props.room.players.find(p => p.id === props.me)?.rank === 1 ? 'victory' : 'defeat')
            }
        })
    })
    onBeforeUnmount(() => {timers.forEach(id => window.clearTimeout(id))})
    return { latest, effect, seconds, myTurn, finished, shaking, resultsVisible }
}
