import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
export default class extends Controller {
  static targets = ['file', 'data', 'view']

  static values = {
    url: String,
  }

  change(event) {
    const files = event.target.files
    if (!files.length) return false

    const formData = new FormData()
    formData.append('file', files[0])

    this.element.classList.add('siganushka-media-loading')

    fetch(this.urlValue, {
      method: 'POST',
      body: formData,
      headers: { Accept: 'application/json' },
    }).then(async response => {
      const json = await response.json()
      return response.ok ? Promise.resolve(json) : Promise.reject(json.detail || (`${response.status} ${response.statusText}`))
    }).then(res => {
      event.target.disabled = true
      this.dataTarget.value = res.hash
      this.element.classList.add('siganushka-media-uploaded')
      let preview
      if (res.mime.startsWith('image/')) {
        preview = document.createElement('img')
        preview.src = res.url
      } else if (res.mime.startsWith('video/')) {
        preview = document.createElement('video')
        preview.src = res.url
        preview.controls = true
      } else {
        preview = document.createElement('small')
        preview.textContent = res.name
      }
      this.viewTarget.replaceChildren(preview)
    }).catch(err => {
      alert(err)
      event.target.disabled = false
    }).finally(() => {
      event.target.value = ''
      this.element.classList.remove('siganushka-media-loading')
    })
  }

  paste(event) {
    event.target.files = event.clipboardData.files
    event.target.dispatchEvent(new Event('change', { bubbles: true }))
  }

  drop(event) {
    if (!this.fileTarget.disabled) {
      this.fileTarget.files = event.dataTransfer.files
      this.fileTarget.dispatchEvent(new Event('change', { bubbles: true }))
      this.element.classList.remove('siganushka-media-drag')
    }
  }

  dragenter() {
    if (!this.fileTarget.disabled) {
      this.element.classList.add('siganushka-media-drag')
    }
  }

  dragover(event) {
    // console.log('dragover...', event)
  }

  dragleave() {
    if (!this.fileTarget.disabled) {
      this.element.classList.remove('siganushka-media-drag')
    }
  }

  remove() {
    this.fileTarget.disabled = false
    this.dataTarget.value = ''
    this.viewTarget.replaceChildren()
    this.element.classList.remove('siganushka-media-uploaded')
  }
}
