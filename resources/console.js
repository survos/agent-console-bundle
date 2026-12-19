import { Application, Controller } from './stimulus.js'

class ConsoleController extends Controller {
  static targets = ['panel', 'connection']

  connect() {
    this.localTimes()
    this.timer = setInterval(() => this.refresh(), 1800)
  }

  disconnect() {
    clearInterval(this.timer)
  }

  localTimes() {
    for (const element of this.panelTarget.querySelectorAll('time')) {
      element.textContent = new Date(element.dateTime).toLocaleString([], {
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
      })
    }
    document.title = this.panelTarget.querySelector('form')
      ? 'Input requested · Agent Console'
      : 'Agent Console'
  }

  async refresh() {
    if (this.loading || this.sending) return
    this.loading = true
    try {
      const version = this.panelTarget.firstElementChild.dataset.version
      const response = await fetch(
        'state?version=' + encodeURIComponent(version),
        { cache: 'no-store', signal: AbortSignal.timeout(8000) },
      )
      if (!response.ok) throw Error()
      this.connectionTarget.textContent = 'Local session'
      if (response.status === 200) {
        const html = await response.text()
        if (!this.sending) {
          this.panelTarget.innerHTML = html
          this.localTimes()
        }
      }
    } catch {
      this.connectionTarget.textContent = 'Reconnecting…'
    } finally {
      this.loading = false
    }
  }

  solo({ target }) {
    for (const audio of this.element.querySelectorAll('audio'))
      if (audio !== target) audio.pause()
  }

  submit(event) {
    event.preventDefault()
    const form = event.target
    const data = new FormData(form)
    const values = Object.create(null)
    for (const field of form.querySelectorAll('fieldset')) {
      const key = field.dataset.field
      values[key] = field.querySelector('.text')
        ? data.get(key)
        : data.getAll(key)
    }
    this.send(form, 'submit', values)
  }

  cancel(event) {
    this.send(event.currentTarget.form, 'cancel', null)
  }

  async send(form, action, data) {
    if (this.sending) return
    this.sending = true
    form.inert = true
    try {
      const result = await fetch(action + '-' + form.dataset.id, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data),
        signal: AbortSignal.timeout(8000),
      })
      if (result.status === 422) {
        form.querySelector('[role=alert]').textContent =
          'Check your selections and keep text under 512 bytes.'
      } else if (!result.ok && result.status !== 409) throw Error()
    } catch {
      form.querySelector('[role=alert]').textContent =
        'Could not confirm delivery. Check the connection and try again.'
    } finally {
      form.inert = false
      this.sending = false
      this.refresh()
    }
  }
}

class CarouselController extends Controller {
  static targets = ['controls', 'track', 'prev', 'next', 'position', 'pages']

  connect() {
    this.observer = new ResizeObserver(() => this.measure())
    this.observer.observe(this.trackTarget)
  }
  disconnect() {
    this.observer.disconnect()
  }
  previous() {
    this.move(-1)
  }
  next() {
    this.move(1)
  }
  jump(event) {
    this.go(Number(event.currentTarget.dataset.index))
  }
  move(direction) {
    this.go(this.first + direction)
  }
  go(index) {
    const track = this.trackTarget
    const item = track.children[index]
    if (!item) return
    track.scrollTo({
      left: item.offsetLeft - track.firstElementChild.offsetLeft,
      behavior: matchMedia('(prefers-reduced-motion: reduce)').matches
        ? 'instant'
        : 'smooth',
    })
  }
  measure() {
    const track = this.trackTarget
    if (!this.hasPagesTarget) return
    const overflow = track.scrollWidth - track.clientWidth
    this.controlsTarget.hidden = overflow <= 1 || track.childElementCount < 2
    this.pagesTarget.hidden = this.controlsTarget.hidden
    if (this.controlsTarget.hidden) return
    this.prevTarget.disabled = track.scrollLeft < 1
    this.nextTarget.disabled = track.scrollLeft >= overflow - 1
    const bounds = track.getBoundingClientRect()
    const visible = [...track.children]
      .map((item, index) => {
        const box = item.getBoundingClientRect()
        const center = (box.left + box.right) / 2
        return center > bounds.left && center < bounds.right ? index + 1 : null
      })
      .filter(Boolean)
    this.first = Math.round(
      track.scrollLeft /
        (track.children[1].offsetLeft - track.children[0].offsetLeft),
    )
    for (const [i, thumbnail] of [...this.pagesTarget.children].entries()) {
      thumbnail.setAttribute('aria-current', String(visible.includes(i + 1)))
      thumbnail.classList.toggle(
        'selected',
        track.children[i].querySelector('input').checked,
      )
    }
    const first = visible[0],
      last = visible.at(-1)
    this.positionTarget.textContent =
      (first === last ? first : first + '–' + last) +
      ' of ' +
      track.childElementCount
  }
}

const app = Application.start()
app.register('console', ConsoleController)
app.register('carousel', CarouselController)
