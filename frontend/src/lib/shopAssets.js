import classicalWhite from '@/assets/shop/pieces/classical-white.svg'
import classicalBlack from '@/assets/shop/pieces/classical-black.svg'
import crystalWhite from '@/assets/shop/pieces/crystal-white.svg'
import crystalBlack from '@/assets/shop/pieces/crystal-black.svg'
import marbleWhite from '@/assets/shop/pieces/marble-white.svg'
import marbleBlack from '@/assets/shop/pieces/marble-black.svg'
import royaltyWhite from '@/assets/shop/pieces/royalty-white.svg'
import royaltyBlack from '@/assets/shop/pieces/royalty-black.svg'
import cyberWhite from '@/assets/shop/pieces/cyber-white.svg'
import cyberBlack from '@/assets/shop/pieces/cyber-black.svg'
import crownQueen from '@/assets/shop/kings/crown-queen.svg'
import diamondQueen from '@/assets/shop/kings/diamond-queen.svg'
import flameQueen from '@/assets/shop/kings/flame-queen.svg'
import rosaceaQueen from '@/assets/shop/kings/rosacea-queen.svg'
import royalQueen from '@/assets/shop/kings/royalQueen-queen.svg'
import wingsQueen from '@/assets/shop/kings/wings-queen.svg'
import holyQueen from '@/assets/shop/kings/holyQueen-queen.svg'
import cyberQueen from '@/assets/shop/kings/coreCyberpunk-queen.svg'
import { svgDataUrl } from './shop'

export const PIECE_SETS = {
  classical: { white: classicalWhite, black: classicalBlack },
  crystal: { white: crystalWhite, black: crystalBlack },
  marble: { white: marbleWhite, black: marbleBlack },
  royalty: { white: royaltyWhite, black: royaltyBlack },
  cyber: { white: cyberWhite, black: cyberBlack },
}

export const KING_ICONS = {
  crown: crownQueen,
  diamond: diamondQueen,
  flame: flameQueen,
  rosacea: rosaceaQueen,
  royal: royalQueen,
  wings: wingsQueen,
  holy: holyQueen,
  cyberpunk: cyberQueen,
}

export const pieceAssetFor = (config, color) => {
  const key = config?.asset ?? config?.set

  if (typeof key !== 'string' || !PIECE_SETS[key]) return null

  return PIECE_SETS[key][color] ?? null
}

export const kingIconFor = (config) => {
  const key = config?.asset

  if (typeof key === 'string' && KING_ICONS[key]) return KING_ICONS[key]

  return svgDataUrl(config?.svg)
}
