export type Scenario = 'race' | 'repeat' | 'loss'
export interface Slot {
  restaurantId: number
  start: string
  end: string
}
export interface BookingRequest extends Slot {
  tableId: number
  channel: 'web' | 'app'
}
export interface Reservation extends BookingRequest {
  id: string
  status: string
}
export interface Delivery {
  key: string
  body: BookingRequest
  confirmed?: boolean
}
