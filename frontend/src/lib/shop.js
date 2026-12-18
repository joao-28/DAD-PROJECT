export const svgDataUrl = (svg) => {
  if (typeof svg !== 'string' || svg.trim() === '') return null

  return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg.trim())}`
}

export const pieceToneStyle = (config, color) => {
  const tone = config?.[color]

  if (!tone || typeof tone !== 'object') return null

  const style = {}

  if (typeof tone.background === 'string' && tone.background) {
    style.backgroundColor = tone.background
  }

  if (typeof tone.border === 'string' && tone.border) {
    style.borderColor = tone.border
  }

  if (typeof tone.color === 'string' && tone.color) {
    style.color = tone.color
  }

  return Object.keys(style).length > 0 ? style : null
}
