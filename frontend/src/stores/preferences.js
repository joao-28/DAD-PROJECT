import { defineStore } from 'pinia'
import { ref } from 'vue'

const SQUARE_NUMBERS_KEY = 'damas.squareNumbers'
const SOUND_KEY = 'damas.sound'

export const usePreferencesStore = defineStore('preferences', () => {
  // Off by default; the player opts in from Definições.
  const squareNumbers = ref(localStorage.getItem(SQUARE_NUMBERS_KEY) === 'on')
  const sound = ref(localStorage.getItem(SOUND_KEY) === 'on')

  const setSquareNumbers = (value) => {
    squareNumbers.value = Boolean(value)
    localStorage.setItem(SQUARE_NUMBERS_KEY, squareNumbers.value ? 'on' : 'off')
  }

  const setSound = (value) => {
    sound.value = Boolean(value)
    localStorage.setItem(SOUND_KEY, sound.value ? 'on' : 'off')
  }

  return {
    squareNumbers,
    sound,
    setSquareNumbers,
    setSound,
  }
})
