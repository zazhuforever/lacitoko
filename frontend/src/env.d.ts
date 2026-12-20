/// <reference types="vite/client" />
declare module '*.vue' {
  import type { DefineComponent } from 'vue'
  const component: DefineComponent<object, object, unknown>
  export default component
}

/** bwip-js (hanya dipakai di tes untuk membuat gambar barcode) tidak menyediakan tipe yang terbaca oleh resolusi "Bundler". */
declare module 'bwip-js' {
  const bwipjs: { toBuffer(options: Record<string, unknown>): Promise<Buffer> }
  export default bwipjs
}
