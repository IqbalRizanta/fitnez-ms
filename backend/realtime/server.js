import { createServer } from 'http'
import crypto from 'crypto'
import { Server } from 'socket.io'
import jwt from 'jsonwebtoken'

const PORT = process.env.PORT || 6001
const JWT_SECRET = process.env.JWT_SECRET || 'fitnez-local-jwt-secret'
const INTERNAL_SECRET = process.env.SOCKETIO_INTERNAL_SECRET || JWT_SECRET
const MAX_BODY_BYTES = 65536

function isValidSecret(provided) {
  if (typeof provided !== 'string' || !provided) return false
  const a = Buffer.from(provided)
  const b = Buffer.from(INTERNAL_SECRET)
  if (a.length !== b.length) return false
  return crypto.timingSafeEqual(a, b)
}

const httpServer = createServer((req, res) => {
  if (req.method === 'POST') {
    const headerSecret = req.headers['x-internal-secret']
    if (!isValidSecret(headerSecret)) {
      res.writeHead(401, { 'Content-Type': 'application/json' })
      res.end(JSON.stringify({ ok: false, error: 'Unauthorized' }))
      return
    }

    let body = ''
    let bodyBytes = 0
    let aborted = false

    req.on('data', chunk => {
      bodyBytes += chunk.length
      if (bodyBytes > MAX_BODY_BYTES) {
        aborted = true
        res.writeHead(413, { 'Content-Type': 'application/json' })
        res.end(JSON.stringify({ ok: false, error: 'Payload too large' }))
        req.destroy()
        return
      }
      body += chunk
    })

    req.on('end', () => {
      if (aborted) return
      try {
        const { event, channel, payload } = JSON.parse(body)
        if (typeof event !== 'string' || !event || typeof channel !== 'string' || !channel) {
          res.writeHead(422, { 'Content-Type': 'application/json' })
          res.end(JSON.stringify({ ok: false, error: 'Invalid event or channel' }))
          return
        }
        const roomName = channel.replaceAll('.', '-')
        io.to(roomName).emit(event, payload)
        res.writeHead(200, { 'Content-Type': 'application/json' })
        res.end(JSON.stringify({ ok: true }))
      } catch (e) {
        res.writeHead(400, { 'Content-Type': 'application/json' })
        res.end(JSON.stringify({ ok: false, error: e.message }))
      }
    })
  } else {
    res.writeHead(200, { 'Content-Type': 'text/plain' })
    res.end('Fitnez Socket.io Server')
  }
})

const io = new Server(httpServer, {
  cors: {
    origin: '*',
    methods: ['GET', 'POST'],
  },
})

io.use((socket, next) => {
  const token = socket.handshake.auth?.token || socket.handshake.query?.token
  if (!token) {
    return next(new Error('Authentication required'))
  }
  try {
    const decoded = jwt.verify(token, JWT_SECRET)
    socket.data.userId = decoded.sub || decoded.id
    next()
  } catch {
    next(new Error('Invalid token'))
  }
})

io.on('connection', (socket) => {
  const userId = socket.data.userId

  socket.join(`chat-${userId}`)
  socket.join(`notifications-${userId}`)
  socket.join('attendance-global')

  socket.on('disconnect', () => {
    socket.leave(`chat-${userId}`)
    socket.leave(`notifications-${userId}`)
    socket.leave('attendance-global')
  })
})

httpServer.listen(PORT, '0.0.0.0', () => {
  console.log(`Fitnez Socket.io server running on port ${PORT}`)
})
