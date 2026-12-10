import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

const STORAGE_KEY = 'damas.boardTheme'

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

export const useThemeStore = defineStore('theme', () => {
  const theme = ref(readStored())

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

  return {
    theme,
    hasImages,
    imageFor,
    setTheme,
    clearTheme,
  }
})
