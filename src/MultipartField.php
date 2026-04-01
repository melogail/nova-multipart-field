<?php

namespace Melogail\MultipartField;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Laravel\Nova\Contracts\Deletable as DeletableContract;
use Laravel\Nova\Contracts\Downloadable as DownloadableContract;
use Laravel\Nova\Contracts\Storable as StorableContract;
use Laravel\Nova\Fields\AcceptsTypes;
use Laravel\Nova\Fields\Deletable;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\HasDownload;
use Laravel\Nova\Fields\HasPreview;
use Laravel\Nova\Fields\HasThumbnail;
use Laravel\Nova\Fields\Storable;
use Laravel\Nova\Fields\SupportsDependentFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Support\Fluent;

/**
 * @method static static make(\Stringable|string $name, string|callable|null $attribute = null, string|null $disk = null, callable|null $storageCallback = null)
 */
class MultipartField extends Field implements DeletableContract, DownloadableContract, StorableContract
{
    use AcceptsTypes;
    use Deletable;
    use HasDownload;
    use HasPreview;
    use HasThumbnail;
    use Storable;
    use SupportsDependentFields;

    /**
     * The field's component.
     *
     * @var string
     */
    public $component = 'multipart-field';

    /**
     * Indicates if the element should be shown on the index view.
     *
     * @var bool
     */
    public $showOnIndex = true;

    /**
     * The callback that should be executed to store the file.
     *
     * @var callable(Request, Model|Fluent, string, string, ?string, ?string):mixed
     */
    public $storageCallback;

    /**
     * The callback that should be used to determine the file's storage name.
     *
     * @var (callable(Request, Model|Fluent, string, string, ?string, ?string):string)|null
     */
    public $storeAsCallback;

    /**
     * The column where the file's original name should be stored.
     *
     * @var string|null
     */
    public $originalNameColumn = null;

    /**
     * The column where the file's size should be stored.
     *
     * @var string|null
     */
    public $sizeColumn = null;

    /**
     * Validation rules for each uploaded file (request key {attribute}.*).
     *
     * @var array<int|string, mixed>|callable(NovaRequest): array<int|string, mixed>
     */
    public mixed $eachFileRules = [];

    /**
     * @param  \Stringable|string  $name
     * @param  string|callable|null  $attribute
     * @param  (callable(Request, Model|Fluent, string, string, ?string, ?string):(mixed))|null  $storageCallback
     */
    public function __construct($name, mixed $attribute = null, ?string $disk = null, ?callable $storageCallback = null)
    {
        parent::__construct($name, $attribute);

        $this->disk($disk);

        $this
            ->store(
                $storageCallback ?? function ($request, $model, $attribute, $requestAttribute, $disk, $dir) {
                    return $this->defaultStoreMultiple($request, $model, $attribute, $requestAttribute);
                }
            )
            ->thumbnail(static fn () => null)
            ->preview(static fn () => null)
            ->download(function ($request, $model) {
                $name = $this->originalNameColumn ? $model->{$this->originalNameColumn} : null;
                $paths = $this->resolveStoredPathsForModel($model);

                if ($paths === []) {
                    abort(404);
                }

                return Storage::disk($this->getStorageDisk())->download($paths[0], $name);
            })
            ->delete(function () {
                $disk = Storage::disk($this->getStorageDisk());

                foreach ($this->normalizePathsValue($this->value) as $path) {
                    $disk->delete($path);
                }

                return $this->columnsThatShouldBeDeleted();
            });
    }

    /**
     * Get the disk that the field is stored on.
     */
    public function getStorageDisk(): ?string
    {
        return $this->disk ?: $this->getDefaultStorageDisk();
    }

    /**
     * @return string|array<int, string>|null
     */
    public function getStoragePath(): mixed
    {
        $value = $this->value;

        if (is_array($value)) {
            return $value[0] ?? null;
        }

        return $value;
    }

    /**
     * Specify the callback that should be used to store the file.
     *
     * @param  callable(Request, Model|Fluent, string, string, ?string, ?string):mixed  $storageCallback
     * @return $this
     */
    public function store(callable $storageCallback): static
    {
        $this->storageCallback = $storageCallback;

        return $this;
    }

    /**
     * Specify the callback that should be used to determine each file's storage name.
     *
     * @param  callable(Request, Model|Fluent, string, string, ?string, ?string):string  $storeAsCallback
     * @return $this
     */
    public function storeAs(callable $storeAsCallback): static
    {
        $this->storeAsCallback = $storeAsCallback;

        return $this;
    }

    /**
     * Specify the column where the first file's original name should be stored.
     *
     * @return $this
     */
    public function storeOriginalName(string $column): static
    {
        $this->originalNameColumn = $column;

        return $this;
    }

    /**
     * Specify the column where the combined size of all uploads should be stored.
     *
     * @return $this
     */
    public function storeSize(string $column): static
    {
        $this->sizeColumn = $column;

        return $this;
    }

    /**
     * Set the accept attribute for the file input (e.g. MIME types or extensions).
     *
     * @return $this
     */
    public function accept(string $accept): static
    {
        return $this->withMeta(['accept' => $accept]);
    }

    /**
     * Set validation rules for every file in the upload list (Laravel key: {attribute}.*).
     *
     * The main {@see self::rules()} should treat the field as an array (e.g. required, array, min:1), not as a single file.
     *
     * @return $this
     */
    public function eachFileRules(mixed ...$rules): static
    {
        $this->eachFileRules = count($rules) > 1 ? $rules : ($rules[0] ?? []);

        return $this;
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function resolveEachFileRules(NovaRequest $request): array
    {
        $raw = $this->eachFileRules;

        if ($raw === [] || $raw === null) {
            return [];
        }

        if (is_callable($raw)) {
            $resolved = $raw($request);

            return is_array($resolved) ? $resolved : [$resolved];
        }

        return is_array($raw) ? $raw : [$raw];
    }

    #[\Override]
    public function getRules(NovaRequest $request): array
    {
        $rules = parent::getRules($request);

        $rules[static::existingPathsRequestKey($this->attribute)] = ['nullable', 'string'];

        $each = $this->resolveEachFileRules($request);
        if ($each !== []) {
            $rules[$this->attribute.'.*'] = $each;
        }

        return $rules;
    }

    #[\Override]
    public function getValidationAttributeNames(NovaRequest $request): array
    {
        return [
            ...parent::getValidationAttributeNames($request),
            $this->validationKey().'.*' => $this->name.' (per file)',
        ];
    }

    /**
     * Get an array of the columns that should be deleted and their values.
     */
    protected function columnsThatShouldBeDeleted(): array
    {
        $attributes = [$this->attribute => null];

        if ($this->originalNameColumn) {
            $attributes[$this->originalNameColumn] = null;
        }

        if ($this->sizeColumn) {
            $attributes[$this->sizeColumn] = null;
        }

        return $attributes;
    }

    /**
     * @return array<int, UploadedFile>
     */
    protected function retrieveFilesFromRequest(Request $request, string $requestAttribute): array
    {
        $files = $request->file($requestAttribute);

        if ($files === null) {
            return [];
        }

        $wrapped = Arr::wrap($files);

        return array_values(array_filter(
            $wrapped,
            fn ($file) => $file instanceof UploadedFile && $file->isValid()
        ));
    }

    /**
     * Request key used by the form component to send paths the user chose to keep on update.
     */
    public static function existingPathsRequestKey(string $requestAttribute): string
    {
        return $requestAttribute.'_existing';
    }

    /**
     * Paths the client asked to retain, intersected with what the model already had (prevents arbitrary paths).
     *
     * @return array<int, string>
     */
    protected function retrieveKeptPathsFromRequest(Request $request, object $model, string $requestAttribute): array
    {
        $key = static::existingPathsRequestKey($requestAttribute);

        if (! $request->has($key)) {
            return [];
        }

        $raw = $request->input($key);

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
        } elseif (is_array($raw)) {
            $decoded = $raw;
        } else {
            $decoded = [];
        }

        if (! is_array($decoded)) {
            return [];
        }

        $requested = array_values(array_filter($decoded, static fn ($p) => is_string($p) && $p !== ''));

        $previous = $this->normalizePathsValue(
            $model instanceof Model
                ? ($model->getOriginal($this->attribute) ?? $model->{$this->attribute})
                : ($model->{$this->attribute} ?? [])
        );

        return array_values(array_intersect($requested, $previous));
    }

    /**
     * Default storage: persist each upload and assign the field attribute to an array of stored paths.
     *
     * @param  Model|Fluent  $model
     * @return array<string, mixed>
     */
    protected function defaultStoreMultiple(Request $request, $model, string $attribute, string $requestAttribute): array
    {
        $previous = $this->normalizePathsValue(
            $model instanceof Model
                ? ($model->getOriginal($this->attribute) ?? $model->{$this->attribute})
                : ($model->{$this->attribute} ?? [])
        );

        $pathsBase = $request->has(static::existingPathsRequestKey($requestAttribute))
            ? $this->retrieveKeptPathsFromRequest($request, $model, $requestAttribute)
            : [];

        $files = $this->retrieveFilesFromRequest($request, $requestAttribute);

        $newPaths = [];
        foreach ($files as $file) {
            $newPaths[] = $this->storeOneUploadedFile($file, $request, $model, $attribute, $requestAttribute);
        }

        $merged = array_merge($pathsBase, $newPaths);

        $removed = array_diff($previous, $merged);
        foreach ($removed as $path) {
            if ($path !== '') {
                Storage::disk($this->getStorageDisk())->delete($path);
            }
        }

        $attributes = [$this->attribute => $merged];

        if ($this->originalNameColumn !== null && $files !== []) {
            $attributes[$this->originalNameColumn] = $files[0]->getClientOriginalName();
        }

        if ($this->sizeColumn !== null && $files !== []) {
            $attributes[$this->sizeColumn] = array_sum(array_map(
                static fn (UploadedFile $f) => $f->getSize(),
                $files
            ));
        }

        return $attributes;
    }

    /**
     * @param  Model|Fluent  $model
     */
    protected function storeOneUploadedFile(
        UploadedFile $file,
        Request $request,
        $model,
        string $attribute,
        string $requestAttribute
    ): string {
        if ($this->storeAsCallback === null) {
            return $file->store($this->getStorageDir(), $this->getStorageDisk());
        }

        return $file->storeAs(
            $this->getStorageDir(),
            call_user_func(
                $this->storeAsCallback,
                $request,
                $model,
                $attribute,
                $requestAttribute,
                $this->getStorageDir(),
                $this->getStorageDisk()
            ),
            $this->getStorageDisk()
        );
    }

    /**
     * @param  Model|Fluent  $model
     * @return array<int, string>
     */
    protected function resolveStoredPathsForModel(object $model): array
    {
        return $this->normalizePathsValue($model->{$this->attribute} ?? null);
    }

    /**
     * @return array<int, string>
     */
    protected function normalizePathsValue(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter($value, static fn ($p) => is_string($p) && $p !== ''));
        }

        if (is_string($value) && $value !== '') {
            return [$value];
        }

        return [];
    }

    /**
     * Hydrate the given attribute on the model based on the incoming request.
     *
     * @param  Model|Fluent  $model
     */
    protected function fillAttribute(NovaRequest $request, string $requestAttribute, object $model, string $attribute): mixed
    {
        $uploaded = $this->retrieveFilesFromRequest($request, $requestAttribute);
        $hasExistingPayload = $request->has(static::existingPathsRequestKey($requestAttribute));

        if ($uploaded === [] && ! $hasExistingPayload) {
            return null;
        }

        $hasExistingFile = ! is_null($this->getStoragePath());

        $result = call_user_func(
            $this->storageCallback,
            $request,
            $model,
            $attribute,
            $requestAttribute,
            $this->getStorageDisk(),
            $this->getStorageDir()
        );

        if ($result === true) {
            return null;
        }

        if ($result instanceof Closure) {
            return $result;
        }

        if (! is_array($result)) {
            return $model->{$attribute} = $result;
        }

        foreach ($result as $key => $value) {
            $model->{$key} = $value;
        }

        if ($this->isPrunable() && $hasExistingFile) {
            return function () use ($model, $request) {
                call_user_func(
                    $this->deleteCallback,
                    $request,
                    $model,
                    $this->getStorageDisk(),
                    $this->getStoragePath()
                );
            };
        }

        return null;
    }

    /**
     * Resolve preview URLs for each stored path (detail / index UI).
     *
     * Invokes the same {@see preview()} callback once per path, passing that path string as the first argument
     * (same shape as a single-file field value).
     *
     * @return array<int, string>
     */
    protected function resolvePreviewUrls(): array
    {
        if (! is_callable($this->previewUrlCallback)) {
            return [];
        }

        $urls = [];

        foreach ($this->normalizePathsValue($this->value) as $path) {
            $url = call_user_func($this->previewUrlCallback, $path, $this->getStorageDisk(), $this->resource);

            if (is_string($url) && $url !== '') {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    #[\Override]
    public function jsonSerialize(): array
    {
        return array_merge(parent::jsonSerialize(), [
            'thumbnailUrl' => $this->resolveThumbnailUrl(),
            'previewUrl' => $this->resolvePreviewUrl(),
            'previewUrls' => $this->resolvePreviewUrls(),
            'downloadable' => $this->downloadsAreEnabled && isset($this->downloadResponseCallback) && ! empty($this->value),
            'deletable' => isset($this->deleteCallback) && $this->deletable,
            'acceptedTypes' => $this->acceptedTypes,
        ]);
    }
}
