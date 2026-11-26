<?php

namespace Tests\Unit;

use App\Http\Controllers\ArticleController;
use App\Models\Article;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ArticleControllerTest extends TestCase
{

    public function test_it_creates_an_article_without_an_image_and_redirects_with_success(): void
    {
        // expected database attributes from the request
        $attributes = [
            'title' => 'A sample article',
            'description' => 'An article description',
            'image_path' => '',
        ];

        // Mock the Eloquent Builder
        $query = Mockery::mock(Builder::class);

        // Expect create() to be called exactly once with these attributes
        $query->shouldReceive('create')
            ->once()
            ->with($attributes);

        // Mock the Article model
        $article = Mockery::mock(Article::class);

        // Expect newQuery() to be called once and return our mocked Builder
        // we are passing our mocked builder to the model so that when the controller method calls the query
        // it will use our mocked builder instead of the real one
        // returns our mocked builder
        $article->shouldReceive('newQuery')
            ->once()
            ->andReturn($query);

        // Register the mocked Article in Laravel's service container
        // our article controller expects a article model's instance so we are passing our mocked article model to the controller
        // $this refers to the current test class instance, app() asks Laravel to create/resolve an object,
        // and instance() tells Laravel to use the already-created mocked model instead of creating a real one.

        $this->app->instance(Article::class, $article);


        // Resolve ArticleController (Laravel injects the mocked Article)
        $controller = app(ArticleController::class); // asking to create a object of ArticleController

        // Simulate a POST request without an image or our inputs
        $request = Request::create('/article-form', 'POST', [
            'name' => 'A sample article',
            'description' => 'An article description',
        ]);

        // Execute the controller method
        $response = $controller->createArticle($request);

        // Verify the redirect URL
        $this->assertSame(url('/article-form'), $response->getTargetUrl());

        // Verify the success message
        $this->assertSame(
            'Article added successfully!',
            $response->getSession()->get('success')
        );
    }

     public function test_it_does_not_create_an_article_when_validation_fails(): void
    {
        $article = Mockery::mock(Article::class);
        $article->shouldNotReceive('newQuery');
        $this->app->instance(Article::class, $article);

        //expected exception to be thrown when validation fails
        $this->expectException(ValidationException::class);

        app(ArticleController::class)->createArticle(Request::create('/article-form', 'POST', [
            'name' => '',
            'description' => '',
        ]));

        // so the validation exception is before the create method
        // because we need to tell the expected exception to be thrown when validation fails,
        // and we are not testing the create method here, we are testing the validation
    }

    public function test_it_stores_an_uploaded_image_and_saves_its_filename(): void
    {
        Storage::fake('public'); // fake storage disk for testing



        $query = Mockery::mock(Builder::class);

        //validate the attributes passed to the create method, including the image filename format and existence in storage
        $query->shouldReceive('create')
            ->once()
            ->with(Mockery::on(function (array $attributes): bool {
                $this->assertSame('An article with an image', $attributes['title']);
                $this->assertSame('Article description', $attributes['description']);
                $this->assertMatchesRegularExpression('/^\d+_[a-f0-9]+\.png$/', $attributes['image_path']);
                Storage::disk('public')->assertExists('articles/' . $attributes['image_path']);

                return true; // if an asertion fails, the boolean won't be returned and test will fail.
            }));
        // Mockery::on defines a custom condition for checking the attributes passed to the create method.



        $article = Mockery::mock(Article::class);

        $article->shouldReceive('newQuery')
            ->once()
            ->andReturn($query); //using the mocked query in place of the real one, so that when the controller method calls the query, it will use our mocked builder instead of the real one.


        $this->app->instance(Article::class, $article);

    //simulate a POST request with an uploaded image
        $request = Request::create('/article-form', 'POST', [
            'name' => 'An article with an image',
            'description' => 'Article description',
        ], [], [
            'image' => UploadedFile::fake()->image('cover.png'), //fake image file for testing
        ]);

        $response = app(ArticleController::class)->createArticle($request);

        $this->assertSame(url('/article-form'), $response->getTargetUrl());
        $this->assertSame(
            'Article added successfully!',
            $response->getSession()->get('success')
        );
    }

}
