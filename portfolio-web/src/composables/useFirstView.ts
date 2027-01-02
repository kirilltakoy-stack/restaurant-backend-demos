import { onMounted, onUnmounted, useTemplateRef } from 'vue'

// Скрытая вкладка не должна обращаться к API до первого показа.
export function useFirstView(open: () => void) {
  const panel = useTemplateRef<HTMLElement>('panel')
  let observer: IntersectionObserver
  onMounted(() => {
    observer = new IntersectionObserver(
      (entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) return
        observer.disconnect()
        open()
      },
      { rootMargin: '200px' },
    )
    observer.observe(panel.value!)
  })
  onUnmounted(() => observer.disconnect())
}
