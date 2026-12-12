import test from "node:test"
import assert from "node:assert/strict"

import {
    applyMove,
    generateBoard,
    getLegalMoves,
} from "../game/engine.js"

test("white pawn can move forward on the initial board", () => {
    const board = generateBoard()
    const moves = getLegalMoves(board, "white")

    assert.ok(moves.length > 0)
    assert.ok(
        moves.some(
            (move) =>
                move.from.row === 5 &&
                move.from.col === 1 &&
                move.to.row === 4 &&
                move.to.col === 2,
        ),
    )
})

test("a moving pawn turns into a king on the last row", () => {
    const board = generateBoard()

    board[5][1] = null
    board[1][2] = { color: "white", king: false }

    const nextBoard = applyMove(board, "white", [
        { row: 1, col: 2 },
        { row: 0, col: 1 },
    ])

    assert.equal(nextBoard[0][1].color, "white")
    assert.equal(nextBoard[0][1].king, true)
})

test("capturing is mandatory when a capture is available", () => {
    const board = generateBoard()

    // White pawn on (4,3) can capture the black pawn on (3,2).
    board[3][2] = { color: "black", king: false }
    board[4][3] = { color: "white", king: false }

    const moves = getLegalMoves(board, "white")

    assert.ok(moves.length > 0)
    assert.ok(moves.every((move) => move.captured.length > 0))
})
