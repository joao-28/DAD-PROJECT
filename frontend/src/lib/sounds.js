import { usePreferencesStore } from '@/stores/preferences'

let audioContext = null

const getAudioContext = () => {
  if (typeof window === 'undefined') return null

  const AudioContextClass = window.AudioContext || window.webkitAudioContext

  if (!AudioContextClass) return null

  if (audioContext === null) {
    audioContext = new AudioContextClass()
  }

  if (audioContext.state === 'suspended') {
    audioContext.resume().catch(() => {})
  }

  return audioContext
}

const playTone = ({
  frequency,
  endFrequency = null,
  duration = 0.1,
  type = 'sine',
  volume = 0.07,
  delay = 0,
}) => {
  const preferencesStore = usePreferencesStore()

  if (!preferencesStore.sound) return

  const audio = getAudioContext()

  if (!audio) return

  const start = audio.currentTime + delay
  const oscillator = audio.createOscillator()
  const gain = audio.createGain()

  oscillator.type = type
  oscillator.frequency.setValueAtTime(frequency, start)

  if (endFrequency !== null) {
    oscillator.frequency.exponentialRampToValueAtTime(
      endFrequency,
      start + duration,
    )
  }

  gain.gain.setValueAtTime(0.0001, start)
  gain.gain.exponentialRampToValueAtTime(volume, start + 0.01)
  gain.gain.exponentialRampToValueAtTime(0.0001, start + duration)

  oscillator.connect(gain)
  gain.connect(audio.destination)
  oscillator.start(start)
  oscillator.stop(start + duration + 0.02)
}

export const playMoveSound = () =>
  playTone({
    frequency: 460,
    endFrequency: 300,
    duration: 0.09,
    type: 'triangle',
    volume: 0.06,
  })

export const playCaptureSound = () => {
  playTone({
    frequency: 220,
    endFrequency: 150,
    duration: 0.12,
    type: 'square',
    volume: 0.05,
  })
  playTone({
    frequency: 330,
    endFrequency: 190,
    duration: 0.12,
    type: 'square',
    volume: 0.04,
    delay: 0.08,
  })
}

export const playPromotionSound = () => {
  playTone({ frequency: 523, duration: 0.12, type: 'sine', volume: 0.06 })
  playTone({
    frequency: 784,
    duration: 0.18,
    type: 'sine',
    volume: 0.06,
    delay: 0.1,
  })
}

// Browsers only allow audio after a user gesture; unlock the context on the
// first interaction so opponent and bot moves are audible too.
if (typeof window !== 'undefined') {
  const unlockAudio = () => {
    getAudioContext()
    window.removeEventListener('pointerdown', unlockAudio)
  }

  window.addEventListener('pointerdown', unlockAudio, { once: true })
}
