import test from "node:test"
import assert from "node:assert/strict"

import { createSocketAuth, resolveSocketIdentity } from "../auth.js"

const makeSocket = (auth) => ({
    handshake: { auth },
    data: {},
})

const runMiddleware = (middleware, socket) => {
    return new Promise((resolve) => {
        middleware(socket, (error) => resolve(error ?? null))
    })
}

test("a valid token binds the socket to the verified user", async () => {
    const middleware = createSocketAuth({
        verifyToken: async () => ({ id: "7", name: "Ana", guest: false }),
    })
    const socket = makeSocket({ token: "valid-token" })

    const error = await runMiddleware(middleware, socket)

    assert.equal(error, null)
    assert.deepEqual(socket.data.user, { id: "7", name: "Ana", guest: false })
})

test("an invalid token rejects the connection", async () => {
    const middleware = createSocketAuth({
        verifyToken: async () => null,
    })
    const socket = makeSocket({ token: "invalid-token" })

    const error = await runMiddleware(middleware, socket)

    assert.ok(error instanceof Error)
    assert.equal(error.message, "unauthorized")
    assert.equal(socket.data.user, undefined)
})

test("a connection without a token stays a guest", async () => {
    const middleware = createSocketAuth({
        verifyToken: async () => {
            throw new Error("the verifier must not run for guests")
        },
    })
    const socket = makeSocket({})

    const error = await runMiddleware(middleware, socket)

    assert.equal(error, null)
    assert.equal(socket.data.user, null)
})

test("a verified user cannot be impersonated through join", () => {
    const socket = {
        id: "abc123",
        data: { user: { id: "7", name: "Ana", guest: false } },
    }

    const identity = resolveSocketIdentity(socket, {
        id: "999",
        name: "Mallory",
        guest: false,
    })

    assert.deepEqual(identity, { id: "7", name: "Ana", guest: false })
})

test("guests get a server-generated id and keep only the display name", () => {
    const socket = { id: "xyz789", data: { user: null } }

    const identity = resolveSocketIdentity(socket, {
        id: "999",
        name: "  Rui  ",
        guest: false,
    })

    assert.deepEqual(identity, { id: "guest-xyz789", name: "Rui", guest: true })
})
