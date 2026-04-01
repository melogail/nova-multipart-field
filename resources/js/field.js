import IndexField from './components/IndexField'
import DetailField from './components/DetailField'
import FormField from './components/FormField'
import PreviewField from './components/PreviewField'

Nova.booting((app, store) => {
  app.component('index-multipart-field', IndexField)
  app.component('detail-multipart-field', DetailField)
  app.component('form-multipart-field', FormField)
  // app.component('preview-multipart-field', PreviewField)
})
