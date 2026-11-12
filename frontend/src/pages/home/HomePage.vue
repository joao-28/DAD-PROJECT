<template>
  <div class="flex justify-center mt-10">
    <Card class="w-full max-w-md">
      <CardHeader>
        <CardTitle class="text-3xl font-bold text-center">
          Checkers Game
        </CardTitle>
        <CardDescription class="text-center">
          Online multiplayer checkers platform
        </CardDescription>
      </CardHeader>
      <CardContent class="space-y-6">
        <p class="text-sm text-muted-foreground text-center">
          The game board and matchmaking will live here.
        </p>

        <div class="flex justify-center pb-4">
          <RouterLink :to="{name:'about'}">
            <Button variant="secondary">About the project</Button>
          </RouterLink>
        </div>
      </CardContent>
    </Card>
  </div>
</template>

<script setup>
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle
} from '@/components/ui/card'
</script>
