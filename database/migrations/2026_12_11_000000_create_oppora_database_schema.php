<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            if (DB::table('users')->exists()) {
                throw new RuntimeException('The starter users table contains accounts without roles. Resolve their roles before upgrading.');
            }

            // The starter migration has already run on developer databases.
            Schema::drop('users');

            // SQLite DDL preserves the declared VARCHAR sizes and CHECK constraints.
            DB::statement(<<<'SQL'
                CREATE TABLE users (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    full_name VARCHAR(255) NOT NULL,
                    email VARCHAR(255) NOT NULL UNIQUE,
                    password VARCHAR(255) NOT NULL,
                    role VARCHAR(20) NOT NULL CHECK (role IN ('student', 'company')),
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE students (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER NOT NULL UNIQUE REFERENCES users(id),
                    university VARCHAR(255) NULL,
                    major VARCHAR(255) NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE companies (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER NOT NULL UNIQUE REFERENCES users(id),
                    name VARCHAR(255) NOT NULL,
                    industry VARCHAR(255) NULL,
                    location VARCHAR(255) NULL,
                    website VARCHAR(255) NULL,
                    description TEXT NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE cvs (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    student_id INTEGER NOT NULL UNIQUE REFERENCES students(id),
                    file_name VARCHAR(255) NOT NULL,
                    file_path VARCHAR(255) NOT NULL UNIQUE,
                    file_size_kb INTEGER NOT NULL,
                    uploaded_at DATETIME NOT NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE opportunities (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    company_id INTEGER NOT NULL REFERENCES companies(id),
                    title VARCHAR(255) NOT NULL,
                    type VARCHAR(20) NOT NULL CHECK (type IN ('internship', 'entry_level_job')),
                    field VARCHAR(100) NOT NULL,
                    description TEXT NOT NULL,
                    requirements TEXT NOT NULL,
                    responsibilities TEXT NOT NULL,
                    deadline DATE NOT NULL,
                    status VARCHAR(10) NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed')),
                    posted_at DATETIME NOT NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE applications (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    student_id INTEGER NOT NULL REFERENCES students(id),
                    opportunity_id INTEGER NOT NULL REFERENCES opportunities(id),
                    submitted_at DATETIME NOT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'under_review', 'accepted', 'rejected')),
                    status_updated_at DATETIME NOT NULL,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    UNIQUE (student_id, opportunity_id)
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE application_status_histories (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    application_id INTEGER NOT NULL REFERENCES applications(id),
                    old_status VARCHAR(20) NULL CHECK (old_status IN ('pending', 'under_review', 'accepted', 'rejected')),
                    new_status VARCHAR(20) NOT NULL CHECK (new_status IN ('pending', 'under_review', 'accepted', 'rejected')),
                    changed_by INTEGER NULL REFERENCES users(id),
                    changed_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE skills (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    name VARCHAR(100) NOT NULL UNIQUE,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE student_skill (
                    student_id INTEGER NOT NULL REFERENCES students(id),
                    skill_id INTEGER NOT NULL REFERENCES skills(id),
                    PRIMARY KEY (student_id, skill_id)
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE interests (
                    id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                    name VARCHAR(100) NOT NULL UNIQUE,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL
                )
                SQL);

            DB::statement(<<<'SQL'
                CREATE TABLE student_interest (
                    student_id INTEGER NOT NULL REFERENCES students(id),
                    interest_id INTEGER NOT NULL REFERENCES interests(id),
                    PRIMARY KEY (student_id, interest_id)
                )
                SQL);
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            Schema::drop('student_interest');
            Schema::drop('interests');
            Schema::drop('student_skill');
            Schema::drop('skills');
            Schema::drop('application_status_histories');
            Schema::drop('applications');
            Schema::drop('opportunities');
            Schema::drop('cvs');
            Schema::drop('companies');
            Schema::drop('students');
            Schema::drop('users');

            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        });
    }
};
