import {defineConfig} from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from 'tailwindcss'
import autoprefixer from 'autoprefixer'
import sharp from 'sharp'
import {mkdir} from 'node:fs/promises'
await mkdir('resources/art',{recursive:true})
await Promise.all(['fleet','commanders','zones'].map(name =>
  sharp('public/art/'+name+'.png').webp({quality:87}).toFile('resources/art/'+name+'.webp')
))
export default defineConfig({
  plugins: [vue()], publicDir:false, base:'/build/',
  css:{postcss:{plugins:[tailwindcss({content:['./resources/js/**/*.{vue,ts}'],corePlugins:{preflight:false}}),autoprefixer()]}},
  build:{outDir:'public/build',emptyOutDir:true,manifest:'manifest.json',rollupOptions:{input:'resources/js/main.ts'}}
})
