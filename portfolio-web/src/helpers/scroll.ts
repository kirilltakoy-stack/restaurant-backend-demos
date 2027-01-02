// Элементы идут на странице сверху вниз. Проверяем, что все они видны целиком.
export function isInView(...elements: HTMLElement[]) {
  return (
    elements[0].getBoundingClientRect().top >= 0 &&
    elements.at(-1)!.getBoundingClientRect().bottom <= innerHeight
  )
}

export function scrollToStart(element: HTMLElement) {
  element.scrollIntoView({
    block: 'start',
    behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
  })
}
