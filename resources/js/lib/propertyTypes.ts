export const PROPERTY_TYPES = [
  'house',
  'apartment',
  'villa',
  'studio',
  'duplex',
  'townhouse',
  'penthouse',
  'bungalow',
  'guest_house',
  'hotel',
  'land',
  'residential_land',
  'agricultural_land',
  'commercial_land',
  'commercial',
  'office',
  'retail',
  'building',
  'warehouse',
  'other',
] as const

export type PropertyType = (typeof PROPERTY_TYPES)[number]
