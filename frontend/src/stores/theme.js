import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import { kingIconFor } from '@/lib/shopAssets'

const STORAGE_KEY = 'damas.boardTheme'
const SELECTIONS_KEY = 'damas.shopSelections'
const SELECTION_TYPES = ['theme', 'pieces', 'king']

export const THEME_ROLES = [
  { id: 'light_square', label: 'Casa clara' },
  { id: 'dark_square', label: 'Casa escura' },
  { id: 'white_piece', label: 'Peça branca' },
  { id: 'black_piece', label: 'Peça preta' },
  { id: 'white_king', label: 'Dama branca' },
  { id: 'black_king', label: 'Dama preta' },
]

const readStored = () => {
  try {
    const stored = localStorage.getItem(STORAGE_KEY)

    return stored ? JSON.parse(stored) : null
  } catch {
    return null
  }
}

const normalizeSelection = (entry) => {
  if (!entry || typeof entry !== 'object' || typeof entry.key !== 'string') {
    return null
  }

  return {
    key: entry.key,
    name: typeof entry.name === 'string' ? entry.name : entry.key,
    config:
      entry.config && typeof entry.config === 'object' ? entry.config : {},
  }
}

const emptySelections = () => ({
  theme: null,
  pieces: null,
  king: null,
})

const readSelections = () => {
  try {
    const stored = localStorage.getItem(SELECTIONS_KEY)

    if (!stored) return emptySelections()

    const parsed = JSON.parse(stored)

    return {
      theme: normalizeSelection(parsed?.theme),
      pieces: normalizeSelection(parsed?.pieces),
      king: normalizeSelection(parsed?.king),
    }
  } catch {
    return emptySelections()
  }
}

export const useThemeStore = defineStore('theme', () => {
  const theme = ref(readStored())
  const selections = ref(readSelections())

  const imageFor = (role) =>
    theme.value?.faces?.find((face) => face.role === role)?.face_image_url ?? null

  const hasImages = computed(() => (theme.value?.faces?.length ?? 0) > 0)

  const setTheme = (value) => {
    theme.value = value
      ? {
          id: value.id,
          name: value.name,
          faces: value.faces ?? [],
        }
      : null

    if (theme.value) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(theme.value))
    } else {
      localStorage.removeItem(STORAGE_KEY)
    }
  }

  const clearTheme = () => setTheme(null)

  const persistSelections = () => {
    try {
      localStorage.setItem(SELECTIONS_KEY, JSON.stringify(selections.value))
    } catch {
      // A full or unavailable storage should not break the board.
    }
  }

  const selectedFor = (type) => selections.value?.[type] ?? null

  const selectItem = (type, item) => {
    if (!SELECTION_TYPES.includes(type)) return

    selections.value = {
      ...selections.value,
      [type]: item
        ? normalizeSelection({
            key: item.key,
            name: item.name,
            config: item.config,
          })
        : null,
    }
    persistSelections()
  }

  const clearSelection = (type) => selectItem(type, null)

  const boardThemeColors = computed(
    () => selections.value?.theme?.config ?? null,
  )

  const pieceConfig = computed(() => selections.value?.pieces?.config ?? null)

  const kingIconUrl = computed(() =>
    kingIconFor(selections.value?.king?.config),
  )

  return {
    theme,
    selections,
    hasImages,
    imageFor,
    setTheme,
    clearTheme,
    selectedFor,
    selectItem,
    clearSelection,
    boardThemeColors,
    pieceConfig,
    kingIconUrl,
  }
})
