<template>
  <PanelItem :index="index" :field="field">
    <template #value>
      <div v-if="previewUrls.length" class="flex flex-wrap gap-4">
        <div
          v-for="(url, fileIndex) in previewUrls"
          :key="fileIndex"
          class="flex w-[7.5rem] shrink-0 flex-col items-stretch gap-2 sm:w-32"
        >
          <div
            class="overflow-hidden rounded-md border border-gray-200 bg-gray-50 dark:border-gray-600 dark:bg-gray-900/40"
          >
            <ImageLoader
              v-if="isLikelyImageUrl(url)"
              :src="url"
              :maxWidth="thumbnailSize"
              :rounded="field.rounded"
              aspect="aspect-square"
            />
            <div v-else class="flex aspect-square max-w-[120px] items-center justify-center p-2 text-center text-xs text-gray-500">
              {{ __('File') }} {{ fileIndex + 1 }}
            </div>
          </div>
          <div class="flex flex-col gap-1 text-center">
            <a
              v-if="isLikelyImageUrl(url)"
              :href="url"
              target="_blank"
              rel="noopener noreferrer"
              class="text-xs text-gray-500 hover:text-gray-800 hover:underline dark:hover:text-gray-200"
            >
              {{ __('View') }}
            </a>
            <a
              :href="url"
              :download="suggestedFileName(fileIndex)"
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex items-center justify-center gap-1 text-xs font-medium text-primary-500 hover:underline"
              :dusk="`${field.attribute}-download-${fileIndex}`"
            >
              <Icon name="download" type="micro" class="shrink-0" />
              <span>{{ __('Download') }}</span>
            </a>
          </div>
        </div>
      </div>

      <div v-else-if="fallbackPreviewUrl" class="flex flex-wrap gap-4">
        <div class="flex w-[7.5rem] shrink-0 flex-col items-stretch gap-2 sm:w-32">
          <div
            class="overflow-hidden rounded-md border border-gray-200 bg-gray-50 dark:border-gray-600 dark:bg-gray-900/40"
          >
            <ImageLoader
              v-if="isLikelyImageUrl(fallbackPreviewUrl)"
              :src="fallbackPreviewUrl"
              :maxWidth="thumbnailSize"
              :rounded="field.rounded"
              aspect="aspect-square"
            />
            <div v-else class="flex aspect-square max-w-[120px] items-center justify-center p-2 text-center text-xs text-gray-500">
              {{ __('File') }}
            </div>
          </div>
          <div class="flex flex-col gap-1 text-center">
            <a
              v-if="isLikelyImageUrl(fallbackPreviewUrl)"
              :href="fallbackPreviewUrl"
              target="_blank"
              rel="noopener noreferrer"
              class="text-xs text-gray-500 hover:text-gray-800 hover:underline dark:hover:text-gray-200"
            >
              {{ __('View') }}
            </a>
            <a
              :href="fallbackPreviewUrl"
              :download="suggestedFileName(0)"
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex items-center justify-center gap-1 text-xs font-medium text-primary-500 hover:underline"
              :dusk="`${field.attribute}-download-0`"
            >
              <Icon name="download" type="micro" class="shrink-0" />
              <span>{{ __('Download') }}</span>
            </a>
          </div>
        </div>
      </div>

      <span v-else-if="fieldValue" class="break-words">
        {{ fieldValue }}
      </span>

      <span v-else>&mdash;</span>

      <p v-if="shouldShowToolbar" class="mt-3 flex items-center text-sm">
        <a
          v-if="field.downloadable"
          :dusk="field.attribute + '-download-link'"
          class="inline-flex cursor-pointer items-center text-gray-500"
          tabindex="0"
          @keydown.enter.prevent="download"
          @click.prevent="download"
        >
          <Icon name="download" type="micro" class="mr-2" />
          <span class="mt-1">{{ __('Download') }}</span>
        </a>
      </p>
    </template>
  </PanelItem>
</template>

<script>
import { FieldValue } from 'laravel-nova'
import { Icon } from 'laravel-nova-ui'

const THUMBNAIL_MAX_PX = 120

export default {
  components: { Icon },

  mixins: [FieldValue],

  props: ['index', 'resource', 'resourceName', 'resourceId', 'field'],

  data() {
    return {
      thumbnailSize: THUMBNAIL_MAX_PX,
    }
  },

  methods: {
    download() {
      const { resourceName, resourceId } = this
      const attribute = this.fieldAttribute

      const link = document.createElement('a')
      link.href = `/nova-api/${resourceName}/${resourceId}/download/${attribute}`
      link.download = 'download'
      document.body.appendChild(link)
      link.click()
      document.body.removeChild(link)
    },

    isLikelyImageUrl(url) {
      if (!url || typeof url !== 'string') {
        return false
      }

      const path = url.split('?')[0].toLowerCase()

      return /\.(jpg|jpeg|png|gif|webp|bmp|svg|avif|heic|heif)$/.test(path)
    },

    suggestedFileName(fileIndex) {
      const paths = this.storedPathList
      if (paths[fileIndex]) {
        const base = paths[fileIndex].split('/').pop()

        return base && base !== '' ? base : `file-${fileIndex + 1}`
      }

      return `file-${fileIndex + 1}`
    },
  },

  computed: {
    previewUrls() {
      const urls = this.field.previewUrls

      if (Array.isArray(urls) && urls.length > 0) {
        return urls.filter((u) => typeof u === 'string' && u !== '')
      }

      return []
    },

    storedPathList() {
      const v = this.field.value

      if (Array.isArray(v)) {
        return v.filter((p) => typeof p === 'string' && p !== '')
      }

      if (typeof v === 'string' && v !== '') {
        return [v]
      }

      return []
    },

    fallbackPreviewUrl() {
      if (this.previewUrls.length > 0) {
        return null
      }

      return this.field.previewUrl || this.field.thumbnailUrl || null
    },

    hasValue() {
      return Boolean(this.previewUrls.length > 0 || this.fallbackPreviewUrl || this.fieldValue)
    },

    shouldShowToolbar() {
      return Boolean(
        this.field.downloadable &&
          this.hasValue &&
          this.previewUrls.length === 0 &&
          !this.fallbackPreviewUrl,
      )
    },
  },
}
</script>
