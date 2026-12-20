let texture = ''
/** Generate one tile of wind-driven ripples with a fixed light direction. */
export function seaSurface() {
    if (texture) return texture
    const size = 448
    const canvas = document.createElement('canvas')
    canvas.width = canvas.height = size
    const ctx = canvas.getContext('2d')
    if (!ctx) return 'none'
    const heights = new Float32Array(size * size)
    const picture = ctx.createImageData(size, size)
    const pixels = picture.data
    const blend = (a: number, b: number, p: number) => a + (b - a) * p * p * (3 - 2 * p)
    // All fields wrap around the tile to avoid seams while the swells drift.
    for (let octave = 0; octave < 6; octave++) {
        const nx = 4 << octave, ny = 9 << octave
        const noise = Float32Array.from({length: nx * ny}, () => Math.random() - .5)
        const weight = .59 ** octave
        for (let j = 0; j < size; j++) {
            for (let i = 0; i < size; i++) {
                const index = j * size + i
                const u = (i + heights[index] * 12 + size) / size * nx
                const v = (j + heights[index] * 15 + size) / size * ny
                const x = Math.floor(u) % nx, y = Math.floor(v) % ny
                const x1 = (x + 1) % nx, y1 = (y + 1) % ny
                const a = blend(noise[y * nx + x], noise[y * nx + x1], u % 1)
                const b = blend(noise[y1 * nx + x], noise[y1 * nx + x1], u % 1)
                heights[index] += blend(a, b, v % 1) * weight
            }
        }
    }
    for (let j = 0; j < size; j++) {
        for (let i = 0; i < size; i++) {
            const k = j * size + i
            const dy = heights[k] - heights[((j + 1) % size) * size + i]
            const dx = heights[k] - heights[j * size + (i + 1) % size]
            const slope = dy - .45 * dx
            const reflect = 74 + heights[k] * 85 + slope * 1500 + Math.max(0, slope - .03) * 3100
            pixels[k * 4] = pixels[k * 4 + 1] = pixels[k * 4 + 2] = reflect
            pixels[k * 4 + 3] = 255
        }
    }
    ctx.putImageData(picture, 0, 0)
    texture = 'url(' + canvas.toDataURL() + ')'
    return texture
}
