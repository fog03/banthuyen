import * as THREE from 'three'

/**
 * Each ship's origin is its centre at sea level. One unit is one chart cell,
 * the bow points along +X and the vertical axis is Z. Bake each orthographic
 * view once so dragging a fleet or waiting for a turn costs no GPU frames.
 */
function buildHull(id: number, length: number) {
    const ship = new THREE.Group()
    const steel = 0x7793a8, deck = 0x48667b, light = 0xc4d6df
    const dark = 0x253948, glass = 0x162d39, ochre = 0xffb649
    const half = length / 2 - .085
    const finish = new Map<number, THREE.MeshStandardMaterial>()

    function part(g: THREE.BufferGeometry, color: number, x: number, y: number, z: number) {
        let material = finish.get(color)
        if (!material) {
            material = new THREE.MeshStandardMaterial({ color, roughness: .69, metalness: .15 })
            finish.set(color, material)
        }
        const m = new THREE.Mesh(g, material)
        m.position.set(x, y, z)
        m.castShadow = m.receiveShadow = true
        ship.add(m)
        return m
    }
    const box = (x: number, y: number, z: number, w: number, d: number, h: number, c: number) =>
        part(new THREE.BoxGeometry(w, d, h), c, x, y, z)
    function tower(x: number, y: number, z: number, r: number, h: number, c: number, tip = r) {
        const m = part(new THREE.CylinderGeometry(tip, r, h, 12), c, x, y, z)
        m.rotation.x = Math.PI / 2
        return m
    }
    function layer(points: number[][], height: number, z: number, c: number, scale = 1) {
        const shape = new THREE.Shape(points.map(([x, y]) => new THREE.Vector2(x * scale, y * scale)))
        return part(new THREE.ExtrudeGeometry(shape, {
            depth: height, bevelSegments: 1, bevelSize: .012, bevelThickness: .012
        }), c, 0, 0, z)
    }
    function bridge(x: number, y: number, size: number) {
        box(x, y, .23, size, size * .9, .18, deck)
        box(x + .025, y, .34, size * .84, size, .055, glass)
        box(x + .025, y, .389, size * .82, size, .05, light)
        tower(x - .029, y, .47, .061, .19, steel, .022)
        box(x - .029, y, .562, .045, .22, .035, dark).rotation.z = .3
        tower(x + size * .29, y, .43, .022, .038, ochre)
    }
    function gun(x: number, positive: boolean, scale: number) {
        const dir = positive ? 1 : -1
        tower(x, 0, .189, .128 * scale, .071, dark)
        tower(x, 0, .25, .118 * scale, .103, light, .099 * scale)
        box(x + .03 * dir, 0, .269, .143 * scale, .189 * scale, .088, steel)
        for (const side of [-1, 1]) {
            box(x + dir * .196 * scale, side * .041 * scale, .278, .25 * scale, .033 * scale, .04, dark)
            box(x + dir * .303 * scale, side * .041 * scale, .278, .074 * scale, .029 * scale, .04, light)
        }
    }
    if (id === 3) {
        const hull = part(new THREE.SphereGeometry(1, 28, 16), deck, .04, 0, .043)
        hull.scale.set(half - .08, .228, .212)
        box(-half + .23, 0, .02, .219, .689, .041, steel)
        box(-half + .185, 0, .12, .231, .046, .24, dark)
        box(.18, 0, .203, 1.03, .12, .067, steel)
        box(.17, 0, .32, .35, .156, .18, dark)
        box(.21, 0, .38, .109, .68, .044, steel)
        box(.17, 0, .413, .309, .116, .04, deck)
        tower(.23, 0, .518, .024, .22, ochre)
        for (let k = 0; k < 4; k++) tower(-.15 - .164 * k, 0, .249 - k * .006, .047, .019, dark)
        box(-half + .074, 0, .03, .041, .189, .07, ochre)
        return ship
    }

    const beam = [.31, .346, .298, 0, .273][id]
    const profile = [[half, 0], [half * .816, beam * .65], [half * .505, beam],
        [-half * .77, beam], [-half, beam * .71], [-half, -beam * .71],
        [-half * .77, -beam], [half * .505, -beam], [half * .816, -beam * .65]]
    layer(profile, .092, -.068, dark)
    layer(profile, .068, .031, light, .977)
    layer(profile, .025, .104, deck, .935)
    if (id === 0) {
        const runway = [[-2.38, -.284], [-1.44, -.284], [-1.24, -.406], [.7, -.406],
            [1.03, -.31], [2.29, -.31], [2.383, -.214], [2.383, .239], [1.37, .239],
            [1.13, .402], [-1.55, .402], [-1.795, .28], [-2.38, .28]]
        layer(runway, .039, .141, light)
        layer(runway, .019, .186, deck, .975)
        for (const s of [-1, 1]) {
            box(-.65, .013 + .158 * s, .223, 3.18, .018, .009, light).rotation.z = -.068
            box(1.603, .013 + .195 * s, .223, 1.27, .02, .009, light)
        }
        for (let k = 0; k < 15; k++)
            box(-2.18 + k * .218, .104 - k * .0145, .224, .126, .017, .009, ochre).rotation.z = -.068
        bridge(.06, .244, .21)
        bridge(.354, .244, .182)
        for (const x of [-1.16, -.811, -.455, -.093]) {
            box(x, -.271, .258, .269, .052, .047, light)
            box(x - .016, -.271, .261, .085, .20, .028, steel).rotation.z = -.18
            box(x - .097, -.271, .267, .043, .129, .03, light)
        }
        box(1.576, 0, .229, 1.04, .025, .02, ochre)
    } else {
        const scale = id === 1 ? 1.02 : id === 2 ? .89 : .7
        const cabin = id === 1 ? .39 : .23
        box(0, 0, .175, half, beam * 1.27, .089, steel)
        bridge(cabin, 0, .311 * scale)
        gun(half - .456 * scale, true, scale)
        if (id === 1) {
            gun(.998, true, 1.02)
            gun(-1.379, false, 1.11)
            gun(-.963, false, .99)
        } else {
            const x = -.721 * half
            part(new THREE.RingGeometry(.127, .141, 18), ochre, x, 0, .15)
            box(x, 0, .151, .055, .023, .022, light)
            for (const s of [-1, 1]) box(x + s * .047, 0, .151, .02, .119, .022, light)
        }
        for (let i = 0; i < (id === 4 ? 1 : 2); i++) {
            const x = -.067 - i * .26
            tower(x, 0, .29, .114 * scale, .16, steel, .101 * scale)
            tower(x, 0, .389, .085 * scale, .068, dark)
            tower(x, 0, .427, .062 * scale, .009, glass)
        }
        for (const s of [-1, 1]) {
            for (let k = -2; k < 3; k++)
                box(k * .197 * scale, s * beam * .708, .192, .126 * scale, .053, .052, k === 2 ? ochre : light)
        }
        if (id !== 4) {
            tower(-.619, 0, .302, .105, .198, steel, .066)
            box(-.619, 0, .41, .108, .295, .028, light).rotation.z = -.361
        }
    }
    return ship
}

export function renderFleet() {
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true })
    const scene = new THREE.Scene()
    const camera = new THREE.OrthographicCamera(-1, 1, .5, -.5, .1, 24)
    camera.position.z = 6
    const key = new THREE.DirectionalLight(0xfff1da, 2.65)
    key.position.set(3, 5, 4)
    key.castShadow = true
    key.shadow.mapSize.set(1024, 1024)
    key.shadow.bias = -.001
    renderer.shadowMap.enabled = true
    renderer.shadowMap.type = THREE.PCFSoftShadowMap
    scene.add(key, new THREE.HemisphereLight(0xdff5ff, 0x78c6ff, 1.56))
    try {
        return [5, 4, 3, 3, 2].map((length, id) => {
            const ship = buildHull(id, length)
            ship.rotation.x = Math.PI * .091
            scene.add(ship)
            camera.left = -length / 2
            camera.right = length / 2
            camera.updateProjectionMatrix()
            renderer.setSize(length * 187, 187, false)
            renderer.render(scene, camera)
            const sprite = renderer.domElement.toDataURL('image/png')
            scene.remove(ship)
            ship.traverse(node => {
                if (node instanceof THREE.Mesh) {
                    node.geometry.dispose()
                    node.material.dispose()
                }
            })
            return sprite
        })
    } finally {
        key.shadow.dispose()
        renderer.dispose()
        renderer.forceContextLoss()
    }
}
