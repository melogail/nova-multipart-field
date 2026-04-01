<template>
  <div :class="alignmentClass" class="flex">
    <div
      v-if="fileCount > 0"
      v-tooltip="tooltipText"
      class="relative inline-flex shrink-0"
    >
      <Icon name="document-text" class="h-7 w-7 text-gray-500 dark:text-gray-400" />
      <span
        class="absolute -right-1.5 -top-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-primary-500 px-0.5 text-[10px] font-bold leading-none text-white ring-2 ring-white dark:ring-gray-900"
        :aria-label="String(fileCount)"
      >
        {{ fileCount }}
      </span>
    </div>
    <span v-else class="text-gray-400 dark:text-gray-500">&mdash;</span>
  </div>
</template>

<script>
import { FieldValue } from 'laravel-nova'
import { Icon } from 'laravel-nova-ui'

export default {
  components: { Icon },

  mixins: [FieldValue],

  props: ['viaResource', 'viaResourceId', 'resourceName', 'field'],

  computed: {
    fileCount() {
      const v = this.field.value

      if (Array.isArray(v)) {
        return v.filter((item) => typeof item === 'string' && item !== '').length
      }

      if (typeof v === 'string' && v !== '') {
        return 1
      }

      return 0
    },

    tooltipText() {
      if (this.fileCount === 0) {
        return ''
      }

      const label = this.fileCount === 1 ? '1 file' : `${this.fileCount} files`

      const v = this.field.value
      if (Array.isArray(v) && v.length > 0) {
        const paths = v.filter((p) => typeof p === 'string' && p !== '')
        const names = paths.map((p) => p.split('/').pop() || p).slice(0, 5)
        const extra = paths.length > 5 ? `\n+${paths.length - 5} more` : ''

        return `${label}\n${names.join('\n')}${extra}`
      }

      return label
    },

    alignmentClass() {
      return (
        {
          left: 'items-center justify-start',
          center: 'items-center justify-center',
          right: 'items-center justify-end',
        }[this.field.textAlign] || 'items-center justify-start'
      )
    },
  },
}
</script>
