export interface MenuItem {
  group: string
  price: number
}
export interface Hit extends MenuItem {
  markedName: string
  markedItems: string
}
export interface SearchResult {
  hits: Hit[]
}
