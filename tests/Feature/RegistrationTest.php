<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    use RefreshDatabase;

    public function validData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $overrides);
    }

    /** @test */
    public function 名前が未入力の場合バリデーションメッセージが表示される(): void
    {
        $response = $this->post('/register', $this->validData([
            'name' => '',
        ]));

        $response->assertSessionHasErrors(['name' => 'お名前を入力してください']);
    }

    /** @test */
    public function メールアドレスが未入力の場合バリデーションメッセージが表示される(): void
    {
        $response = $this->post('/register', $this->validData([
            'email' => '',
        ]));

        $response->assertSessionHasErrors(['email' => 'メールアドレスを入力してください']);
    }

    /** @test */
    public function パスワードが8文字未満の場合バリデーションメッセージが表示される(): void
    {
        $response = $this->post('/register', $this->validData([
            'password' => 'pass',
            'password_confirmation' => 'pass',
        ]));

        $response->assertSessionHasErrors(['password' => 'パスワードは8文字以上で入力してください']);
    }

    /** @test */
    public function パスワードが確認用と一致しない場合バリデーションメッセージが表示される(): void
    {
        $response = $this->post('/register', $this->validData([
            'password' => 'password',
            'password_confirmation' => 'notpassword',
        ]));

        $response->assertSessionHasErrors(['password' => 'パスワードと一致しません']);
    }

    /** @test */
    public function パスワードが未入力の場合バリデーションメッセージが表示される(): void
    {
        $response = $this->post('/register', $this->validData([
            'password' => '',
            'password_confirmation' => '',
        ]));

        $response->assertSessionHasErrors(['password' => 'パスワードを入力してください']);
    }

    /** @test */
    public function フォームに内容が入力されていた場合データが正常に保存される(): void
    {
        $response = $this->post('/register', $this->validData());

        $response->assertRedirect();
        $this->assertDatabaseHas('users', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
        ]);
        $this->assertAuthenticated();
    }
}
