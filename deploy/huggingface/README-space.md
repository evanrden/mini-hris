---
title: Mini HRIS
emoji: 🧾
colorFrom: green
colorTo: gray
sdk: docker
app_port: 8080
pinned: false
short_description: Indonesian HR and payroll demo built with Laravel
---

# Mini HRIS — live demo

An HR and payroll system for Indonesian companies: employees, attendance (including
fingerprint-machine imports), leave, overtime and payroll with PPh 21 TER, BPJS and a PDF
payslip. Laravel 13, Livewire 4; PostgreSQL in production, SQLite for this demo.

**Source code and documentation: https://github.com/evanrden/mini-hris**

Everything here is made-up data for one fictional palm-oil company. The two demo logins are
shown on the sign-in page; they are read-only for account settings, and the database goes back
to the demo company every night and whenever the Space restarts.

The Space sleeps when nobody visits for a while, so the first page can take about a minute.
